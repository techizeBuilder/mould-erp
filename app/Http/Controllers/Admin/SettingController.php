<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\OpenAi;
use App\Support\Settings;
use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Administration → Settings: company details, logo, email, WhatsApp and OpenAI. Super Admin only. */
class SettingController extends Controller
{
    public function index(Request $request)
    {
        $sections = Settings::sections();
        $section = array_key_exists((string) $request->query('section'), $sections) ? $request->query('section') : array_key_first($sections);

        return view('admin.settings.index', ['sections' => $sections, 'section' => $section]);
    }

    public function update(Request $request, string $section)
    {
        $fields = Settings::sections()[$section]['fields'] ?? abort(404);

        $rules = ['clear' => ['array'], 'clear.*' => ['string']];
        foreach ($fields as $key => $field) {
            $rules["settings.$key"] = match ($field['type']) {
                'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
                'email' => ['nullable', 'email', 'max:'.($field['max'] ?? 191)],
                'url' => ['nullable', 'url', 'max:'.($field['max'] ?? 191)],
                'number' => ['nullable', 'integer', 'min:'.($field['min'] ?? 1), 'max:'.($field['max_value'] ?? 65535)],
                'select' => ['nullable', 'in:'.implode(',', array_keys($field['options']))],
                'toggle' => ['nullable', 'boolean'],
                default => ['nullable', 'string', 'max:'.($field['max'] ?? 191)],
            };
            if (! empty($field['required'])) {
                $rules["settings.$key"][0] = 'required';
            }
        }
        $data = $request->validate($rules, [], collect($fields)->mapWithKeys(fn ($f, $k) => ["settings.$k" => strtolower($f['label'])])->all());

        $values = $data['settings'] ?? [];
        foreach ($fields as $key => $field) {
            if ($field['type'] === 'image' && $request->hasFile("settings.$key")) {
                $values[$key] = $request->file("settings.$key");
            }
        }
        Settings::save($section, $values, array_intersect($data['clear'] ?? [], array_keys($fields)), $request->user()->id);

        return redirect()->route('admin.settings.index', ['section' => $section])
            ->with('success', Settings::sections()[$section]['label'].' settings saved.');
    }

    /** Tries the saved email / WhatsApp / OpenAI details, so a wrong password or key shows up now, not later. */
    public function test(Request $request, string $section)
    {
        $back = redirect()->route('admin.settings.index', ['section' => $section]);

        try {
            switch ($section) {
                case 'email':
                    $to = $request->validate(['to' => ['required', 'email']])['to'];
                    Mail::raw('This is a test email from '.config('company.name').'. If you can read it, email sending is set up correctly.', function ($m) use ($to) {
                        $m->to($to)->subject('Test email – '.config('company.name'));
                    });

                    return $back->with('success', config('mail.default') === 'log'
                        ? "Email is set to \"Don't send\", so the test went to the log file instead of {$to}."
                        : "Test email sent to {$to}. Check the inbox (and spam).");

                case 'whatsapp':
                    $to = $request->validate(['to' => ['required', 'string', 'regex:/^[0-9+\s-]{10,16}$/']], ['to.regex' => 'Enter a mobile number.'])['to'];
                    WhatsApp::template($to, 'hello_world', 'en_US');

                    return $back->with('success', 'WhatsApp accepted the test message to '.WhatsApp::number($to).' (Meta\'s "hello_world" template).');

                case 'google':
                    $place = \App\Support\GooglePlaces::search('plastic bottle manufacturer in Mumbai', null, 1)['places'][0] ?? null;

                    return $back->with('success', $place
                        ? "Google Places works. First result: {$place['name']}, {$place['address']}."
                        : 'Google Places answered, but found nothing for the test search.');

                case 'openai':
                    $reply = OpenAi::ask('Reply with one short friendly sentence confirming the connection works.', null, 40);

                    return $back->with('success', 'OpenAI replied: '.$reply);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $back->with('error', 'Test failed: '.$e->getMessage());
        }

        abort(404);
    }
}
