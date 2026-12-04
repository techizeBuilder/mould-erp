<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Models\WaContact;
use App\Models\WaMessage;
use App\Support\WhatsApp;
use App\Support\WhatsAppChat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** WhatsApp Chat: an inbox of WhatsApp conversations, to read and reply from the panel. */
class ChatController extends Controller
{
    protected const PAGE = 60;

    public function index(Request $request)
    {
        $contact = $request->query('c') ? WaContact::with(['customer:id,code,company_name', 'lead:id,code,company_name'])->find($request->query('c')) : null;
        if ($contact) {
            WhatsAppChat::markRead($contact);
        }

        $messages = $contact ? $this->messages($contact, $request->integer('before') ?: null) : collect();
        $templates = [];
        $templateError = null;
        if ($contact && WhatsApp::configured()) {
            try {
                $templates = array_values(array_filter(WhatsApp::templates(), fn ($t) => $t['usable']));
            } catch (Throwable $e) {
                $templateError = $e->getMessage();
            }
        }

        return view('whatsapp.index', [
            'contacts' => $this->contacts($request),
            'contact' => $contact,
            'messages' => $messages,
            'hasOlder' => $contact && $messages->isNotEmpty() && $contact->messages()->where('id', '<', $messages->first()->id)->exists(),
            'templates' => $templates,
            'templateError' => $templateError,
            'configured' => WhatsApp::configured(),
        ]);
    }

    /** What changed since the page last asked: new messages, ticks on sent ones, and the chat list. */
    public function poll(Request $request)
    {
        $contact = $request->query('c') ? WaContact::find($request->query('c')) : null;
        $html = '';
        $lastId = $request->integer('after');

        if ($contact) {
            $new = $contact->messages()->with('sender:id,name')->where('id', '>', $lastId)->orderBy('id')->limit(100)->get();
            if ($new->contains->isIncoming()) {
                WhatsAppChat::markRead($contact);
                $contact->refresh();
            }
            $html = $new->map(fn ($m) => view('whatsapp._message', ['m' => $m])->render())->join('');
            $lastId = $new->last()?->id ?? $lastId;
            $statuses = $contact->messages()->where('direction', 'out')->latest('id')->limit(100)->get(['id', 'status', 'error'])
                ->mapWithKeys(fn ($m) => [$m->id => ['status' => $m->status, 'error' => $m->error]]);
        }

        return response()->json([
            'html' => $html,
            'lastId' => $lastId,
            'statuses' => $statuses ?? [],
            'window' => $contact ? ['open' => $contact->windowOpen(), 'closes' => $contact->windowClosesAt()?->toIso8601String()] : null,
            'contacts' => view('whatsapp._contacts', ['contacts' => $this->contacts($request), 'contact' => $contact])->render(),
            'unread' => WhatsAppChat::unreadTotal(),
        ]);
    }

    public function send(Request $request, WaContact $contact)
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:4096', 'required_without:file'],
            'file' => ['nullable', 'file', 'max:16384', 'mimes:jpg,jpeg,png,mp4,3gp,mp3,ogg,aac,amr,m4a,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv'],
            'reply_to' => ['nullable', 'string', 'max:191'],
        ], ['body.required_without' => 'Type a message or attach a file.', 'file.max' => 'Files can be up to 16 MB.']);

        if (! $contact->windowOpen()) {
            return $this->answer($request, null, 'More than 24 hours have passed since their last message, so WhatsApp only allows a template. Pick one under "Send template".');
        }

        $message = $request->hasFile('file')
            ? WhatsAppChat::sendFile($contact, $request->file('file'), $data['body'] ?? null, $request->user())
            : WhatsAppChat::sendText($contact, trim($data['body']), $request->user(), $data['reply_to'] ?? null);

        return $this->answer($request, $message);
    }

    public function template(Request $request, WaContact $contact)
    {
        $data = $request->validate(['template' => ['required', 'string'], 'params' => ['nullable', 'array'], 'params.*' => ['nullable', 'string', 'max:500']]);
        [$name, $language] = array_pad(explode('|', $data['template'], 2), 2, null);
        $template = collect(WhatsApp::templates())->first(fn ($t) => $t['name'] === $name && $t['language'] === $language && $t['usable']);
        if (! $template) {
            return $this->answer($request, null, 'That template is not approved or no longer exists. Refresh the page and pick again.');
        }
        $params = array_slice(array_values($data['params'] ?? []), 0, $template['params']);
        if (count(array_filter($params, fn ($p) => trim((string) $p) !== '')) < $template['params']) {
            return $this->answer($request, null, 'Fill in every blank of the template ({{1}}, {{2}}, …).');
        }

        return $this->answer($request, WhatsAppChat::sendTemplate($contact, $template, $params, $request->user()));
    }

    /** New chat with a number (or from a customer / lead page). */
    public function start(Request $request)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'name' => ['nullable', 'string', 'max:150']]);

        try {
            $contact = WhatsAppChat::contact($data['phone'], null, $data['name'] ?? null);
        } catch (RuntimeException $e) {
            return redirect()->route('whatsapp.index')->with('error', $e->getMessage());
        }

        return redirect()->route('whatsapp.index', ['c' => $contact->id]);
    }

    public function rename(Request $request, WaContact $contact)
    {
        $contact->forceFill(['name' => $request->validate(['name' => ['nullable', 'string', 'max:150']])['name'] ?: null])->save();

        return redirect()->route('whatsapp.index', ['c' => $contact->id])->with('success', 'Name saved.');
    }

    public function media(Request $request, WaMessage $message)
    {
        try {
            $path = WhatsAppChat::mediaPath($message);
        } catch (Throwable $e) {
            abort(404, $e->getMessage());
        }

        $name = $message->file_name ?: basename($path);

        return Storage::disk('local')->response($path, $name, [
            'Content-Type' => $message->media_mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    protected function answer(Request $request, ?WaMessage $message, ?string $error = null)
    {
        $error ??= $message?->status === 'failed' ? 'Not sent: '.$message->error : null;

        if ($request->expectsJson()) {
            return response()->json([
                'html' => $message ? view('whatsapp._message', ['m' => $message->load('sender:id,name')])->render() : null,
                'id' => $message?->id,
                'error' => $error,
            ], $message || ! $error ? 200 : 422);
        }

        return redirect()->route('whatsapp.index', ['c' => $message?->wa_contact_id ?? $request->route('contact')?->id])->with($error ? 'error' : 'success', $error ?? 'Sent.');
    }

    protected function messages(WaContact $contact, ?int $before)
    {
        return $contact->messages()->with('sender:id,name')
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->latest('id')->limit(self::PAGE)->get()->reverse()->values();
    }

    protected function contacts(Request $request)
    {
        return WaContact::with(['customer:id,company_name', 'lead:id,company_name'])
            ->when($request->query('q'), function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $digits = preg_replace('/\D+/', '', $term);
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('profile_name', 'like', $like)
                    ->when($digits !== '', fn ($w) => $w->orWhere('wa_id', 'like', "%$digits%"))
                    ->orWhereHas('customer', fn ($c) => $c->where('company_name', 'like', $like))
                    ->orWhereHas('lead', fn ($c) => $c->where('company_name', 'like', $like)));
            })
            ->when($request->query('filter') === 'unread', fn ($q) => $q->where('unread_count', '>', 0))
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->limit(100)->get();
    }
}
