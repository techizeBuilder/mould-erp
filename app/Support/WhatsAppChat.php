<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\FoundLead;
use App\Models\Lead;
use App\Models\User;
use App\Models\WaContact;
use App\Models\WaMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * WhatsApp Chat: messages arrive through Meta's webhook (receive()) and are sent from the chat page through the
 * Cloud API. Every message is kept in wa_messages; each number is a WaContact, linked to a customer or lead.
 */
class WhatsAppChat
{
    /** The contact for a number, created (and linked to a customer / lead with that mobile) if new. */
    public static function contact(string $phone, ?string $profileName = null, ?string $name = null): WaContact
    {
        $waId = WhatsApp::number($phone);
        if (strlen($waId) < 10 || strlen($waId) > 15) {
            throw new RuntimeException('That is not a valid mobile number.');
        }

        $contact = WaContact::firstOrNew(['wa_id' => $waId]);
        if ($profileName) {
            $contact->profile_name = mb_substr($profileName, 0, 150);
        }
        if ($name && ! $contact->name) {
            $contact->name = mb_substr($name, 0, 150);
        }
        if (! $contact->exists || (! $contact->customer_id && ! $contact->lead_id)) {
            static::link($contact);
        }
        $contact->save();

        return $contact;
    }

    /** Links a contact to the customer, or else the latest lead, with the same last 10 digits of mobile. */
    public static function link(WaContact $contact): void
    {
        $key = substr($contact->wa_id, -10);
        $like = '%'.substr($key, 0, 5).'%'.substr($key, 5);
        $match = fn ($rows) => $rows->first(fn ($r) => FoundLead::phoneKeyOf($r->phone) === $key);

        $contact->customer_id ??= $match(Customer::where('phone', 'like', $like)->get(['id', 'phone']))?->id;
        if (! $contact->customer_id) {
            $contact->lead_id ??= $match(Lead::where('phone', 'like', $like)->latest('id')->get(['id', 'phone']))?->id;
        }
    }

    // ---- Receiving (webhook) ----------------------------------------------------------------------------------

    /** Handles one webhook call from Meta: new messages and status updates of messages we sent. */
    public static function receive(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $ours = config('services.whatsapp.phone_number_id');
                if ($ours && ($value['metadata']['phone_number_id'] ?? $ours) !== (string) $ours) {
                    continue; // another number on the same app
                }

                $names = collect($value['contacts'] ?? [])->mapWithKeys(fn ($c) => [$c['wa_id'] => $c['profile']['name'] ?? null]);
                foreach ($value['messages'] ?? [] as $m) {
                    static::incoming($m, $names[$m['from']] ?? null);
                }
                foreach ($value['statuses'] ?? [] as $s) {
                    static::status($s);
                }
            }
        }
    }

    protected static function incoming(array $m, ?string $profileName): void
    {
        if (WaMessage::where('wamid', $m['id'])->exists()) {
            return; // Meta can deliver the same webhook twice
        }

        $type = $m['type'] ?? 'unsupported';
        $at = isset($m['timestamp']) ? Carbon::createFromTimestamp((int) $m['timestamp']) : now();
        $data = ['type' => $type, 'body' => null];

        switch ($type) {
            case 'text':
                $data['body'] = $m['text']['body'] ?? '';
                break;
            case 'image': case 'video': case 'audio': case 'document': case 'sticker':
                $media = $m[$type] ?? [];
                $data += ['media_id' => $media['id'] ?? null, 'media_mime' => $media['mime_type'] ?? null, 'file_name' => isset($media['filename']) ? mb_substr($media['filename'], 0, 191) : null];
                $data['body'] = $media['caption'] ?? null;
                break;
            case 'location':
                $l = $m['location'] ?? [];
                $data['body'] = trim(implode("\n", array_filter([$l['name'] ?? null, $l['address'] ?? null, isset($l['latitude']) ? "https://maps.google.com/?q={$l['latitude']},{$l['longitude']}" : null])));
                break;
            case 'button':
                $data['body'] = $m['button']['text'] ?? '';
                break;
            case 'interactive':
                $data['type'] = 'button';
                $data['body'] = $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '';
                break;
            case 'reaction':
                $data['body'] = 'Reacted '.($m['reaction']['emoji'] ?? '').' to a message';
                break;
            case 'contacts':
                $data['body'] = collect($m['contacts'] ?? [])->map(fn ($c) => trim(($c['name']['formatted_name'] ?? '').' '.collect($c['phones'] ?? [])->pluck('phone')->join(', ')))->join("\n");
                break;
            default:
                $data['type'] = 'unsupported';
                $data['body'] = 'A message this panel can\'t show ('.$type.'). Open WhatsApp on the phone to see it.';
        }

        DB::transaction(function () use ($m, $profileName, $data, $at) {
            $contact = static::contact($m['from'], $profileName);
            $message = $contact->messages()->create($data + [
                'direction' => 'in', 'wamid' => $m['id'], 'status' => 'received', 'message_at' => $at,
                'reply_to' => $m['context']['id'] ?? null,
            ]);
            $contact->forceFill([
                'last_message_at' => $at, 'last_incoming_at' => $at, 'last_preview' => mb_substr($message->preview(), 0, 191),
                'unread_count' => $contact->unread_count + 1,
            ])->save();
        });
    }

    protected static function status(array $s): void
    {
        $message = WaMessage::where('wamid', $s['id'] ?? '')->first();
        $new = $s['status'] ?? null;
        if (! $message || ! isset(WaMessage::STATUS_RANK[$new])) {
            return;
        }
        if ($new !== 'failed' && (WaMessage::STATUS_RANK[$message->status] ?? 0) >= WaMessage::STATUS_RANK[$new]) {
            return; // e.g. "delivered" arriving after "read"
        }
        $error = $s['errors'][0] ?? null;
        $message->forceFill([
            'status' => $new,
            'error' => $error ? mb_substr(($error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? 'Failed').' ('.($error['code'] ?? '').')', 0, 500) : $message->error,
        ])->save();
    }

    // ---- Sending ----------------------------------------------------------------------------------------------

    public static function sendText(WaContact $contact, string $body, User $by, ?string $replyTo = null): WaMessage
    {
        return static::deliver($contact, ['type' => 'text', 'body' => $body, 'reply_to' => $replyTo], $by,
            fn () => WhatsApp::text($contact->wa_id, $body, $replyTo));
    }

    /** Sends a photo, video, audio or document, keeping a copy here. */
    public static function sendFile(WaContact $contact, UploadedFile $file, ?string $caption, User $by): WaMessage
    {
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $type = match (true) {
            in_array($mime, ['image/jpeg', 'image/png'], true) => 'image',
            $mime === 'video/mp4' || $mime === 'video/3gpp' => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            default => 'document',
        };
        $name = mb_substr($file->getClientOriginalName() ?: 'file', 0, 191);
        $path = $file->store('whatsapp/'.now()->format('Y/m'), 'local');

        return static::deliver($contact, ['type' => $type, 'body' => $caption ?: null, 'media_path' => $path, 'media_mime' => $mime, 'file_name' => $name], $by,
            function (WaMessage $message) use ($contact, $type, $mime, $name, $caption, $path) {
                $id = WhatsApp::upload(Storage::disk('local')->path($path), $mime, $name);
                $message->forceFill(['media_id' => $id])->save();

                return WhatsApp::media($contact->wa_id, $type, $id, $caption, $name);
            });
    }

    /** Sends an approved template (the only kind of message allowed outside the 24-hour window). */
    public static function sendTemplate(WaContact $contact, array $template, array $params, User $by): WaMessage
    {
        $params = array_values($params);
        $text = preg_replace_callback('/\{\{\s*(\d+)\s*\}\}/', fn ($m) => $params[(int) $m[1] - 1] ?? $m[0], $template['body']);
        $components = $params ? [['type' => 'body', 'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => (string) $p], $params)]] : [];

        return static::deliver($contact, ['type' => 'template', 'body' => trim(($template['header'] ? $template['header']."\n" : '').$text), 'template_name' => $template['name']], $by,
            fn () => WhatsApp::template($contact->wa_id, $template['name'], $template['language'], $components));
    }

    /** Saves the message as "sending", calls WhatsApp, then marks it sent (with WhatsApp's id) or failed. */
    protected static function deliver(WaContact $contact, array $data, User $by, callable $send): WaMessage
    {
        $message = $contact->messages()->create($data + ['direction' => 'out', 'status' => 'sending', 'sent_by' => $by->id, 'message_at' => now()]);
        $contact->forceFill(['last_message_at' => now(), 'last_preview' => mb_substr('You: '.$message->preview(), 0, 191)])->save();

        try {
            $result = $send($message);
            $message->forceFill(['status' => 'sent', 'wamid' => $result['messages'][0]['id'] ?? null])->save();
        } catch (Throwable $e) {
            $message->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }

        return $message;
    }

    /** Opening a chat clears its unread count and tells WhatsApp the latest message was read. */
    public static function markRead(WaContact $contact): void
    {
        if (! $contact->unread_count) {
            return;
        }
        $contact->forceFill(['unread_count' => 0])->save();
        $last = $contact->messages()->where('direction', 'in')->whereNotNull('wamid')->latest('id')->value('wamid');
        if ($last) {
            try {
                WhatsApp::markRead($last);
            } catch (Throwable) {
                // Read receipts are a courtesy; never block opening the chat.
            }
        }
    }

    /** A received file, downloaded from WhatsApp the first time it is opened and kept here after that. */
    public static function mediaPath(WaMessage $message): string
    {
        if ($message->media_path && Storage::disk('local')->exists($message->media_path)) {
            return $message->media_path;
        }
        if (! $message->media_id) {
            throw new RuntimeException('This file is no longer available.');
        }

        $file = WhatsApp::download($message->media_id);
        $ext = static::extension($file['mime']) ?? pathinfo((string) $message->file_name, PATHINFO_EXTENSION) ?: 'bin';
        $path = 'whatsapp/'.now()->format('Y/m').'/'.Str::random(32).'.'.$ext;
        Storage::disk('local')->put($path, $file['body']);
        $message->forceFill(['media_path' => $path, 'media_mime' => $message->media_mime ?: $file['mime']])->save();

        return $path;
    }

    protected static function extension(?string $mime): ?string
    {
        return [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/3gpp' => '3gp',
            'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/aac' => 'aac', 'audio/amr' => 'amr', 'audio/mp4' => 'm4a',
            'application/pdf' => 'pdf',
        ][strtolower(explode(';', (string) $mime)[0])] ?? null;
    }

    public static function unreadTotal(): int
    {
        return (int) WaContact::sum('unread_count');
    }
}
