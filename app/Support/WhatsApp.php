<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * WhatsApp Business Cloud API (Meta), with the details from Administration → Settings → WhatsApp.
 * Outside a 24-hour customer-service window Meta only delivers approved templates.
 */
class WhatsApp
{
    public static function configured(): bool
    {
        return filled(config('services.whatsapp.phone_number_id')) && filled(config('services.whatsapp.token'));
    }

    public static function enabled(): bool
    {
        return (bool) config('services.whatsapp.enabled') && static::configured();
    }

    /** A mobile number in the form WhatsApp wants: digits only, with the country code. */
    public static function number(string $phone): string
    {
        $digits = ltrim(preg_replace('/\D+/', '', $phone), '0');

        return strlen($digits) === 10 ? config('services.whatsapp.country_code', '91').$digits : $digits;
    }

    /** Sends an approved template, e.g. Meta's sample "hello_world" (en_US). */
    public static function template(string $to, string $template, string $language = 'en_US', array $components = []): array
    {
        return static::send($to, ['type' => 'template', 'template' => array_filter([
            'name' => $template, 'language' => ['code' => $language], 'components' => $components ?: null,
        ])]);
    }

    /** Sends plain text (delivered only within 24 hours of the customer's last message). */
    public static function text(string $to, string $body, ?string $replyTo = null): array
    {
        return static::send($to, ['type' => 'text', 'text' => ['preview_url' => true, 'body' => $body]], $replyTo);
    }

    /** Sends an uploaded media id as image / video / audio / document. */
    public static function media(string $to, string $type, string $mediaId, ?string $caption = null, ?string $fileName = null): array
    {
        $media = ['id' => $mediaId];
        if ($caption && $type !== 'audio') {
            $media['caption'] = $caption;
        }
        if ($type === 'document' && $fileName) {
            $media['filename'] = $fileName;
        }

        return static::send($to, ['type' => $type, $type => $media]);
    }

    /** Marks a received message as read (blue ticks on their phone). */
    public static function markRead(string $wamid): void
    {
        static::client()->post(static::url('messages'), ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $wamid]);
    }

    /** Uploads a file to WhatsApp and gives back its media id. */
    public static function upload(string $path, string $mime, string $name): string
    {
        $response = static::client()->attach('file', fopen($path, 'r'), $name, ['Content-Type' => $mime])
            ->post(static::url('media'), ['messaging_product' => 'whatsapp', 'type' => $mime]);

        return static::result($response)['id'] ?? throw new RuntimeException('WhatsApp did not return a media id.');
    }

    /**
     * Downloads a received file.
     *
     * @return array{body: string, mime: string}
     */
    public static function download(string $mediaId): array
    {
        $info = static::result(static::client()->get(static::graph($mediaId)));
        $file = static::client()->timeout(60)->get($info['url'] ?? throw new RuntimeException('WhatsApp gave no link for that file.'));
        if ($file->failed()) {
            throw new RuntimeException('Could not download the file from WhatsApp ('.$file->status().').');
        }

        return ['body' => $file->body(), 'mime' => $info['mime_type'] ?? $file->header('Content-Type')];
    }

    /**
     * Approved message templates of the business account, cached for 10 minutes.
     *
     * @return array<int, array{name: string, language: string, category: ?string, body: string, header: ?string, params: int, usable: bool}>
     */
    public static function templates(bool $fresh = false): array
    {
        $account = config('services.whatsapp.business_account_id');
        if (! $account) {
            return [];
        }
        if ($fresh) {
            Cache::forget('wa-templates');
        }

        return Cache::remember('wa-templates', 600, function () use ($account) {
            $data = static::result(static::client()->get(static::graph("$account/message_templates"), [
                'status' => 'APPROVED', 'limit' => 200, 'fields' => 'name,language,category,components,status',
            ]))['data'] ?? [];

            return collect($data)->map(function ($t) {
                $parts = collect($t['components'] ?? [])->keyBy(fn ($c) => strtoupper($c['type']));
                $body = $parts['BODY']['text'] ?? '';
                $header = $parts['HEADER'] ?? null;
                preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $body, $m);

                return [
                    'name' => $t['name'], 'language' => $t['language'], 'category' => $t['category'] ?? null, 'body' => $body,
                    'header' => ($header['format'] ?? null) === 'TEXT' ? ($header['text'] ?? null) : null,
                    'params' => $m[1] ? max(array_map('intval', $m[1])) : 0,
                    // Templates needing a header image / document or header variables can't be sent from here.
                    'usable' => ! $header || (($header['format'] ?? '') === 'TEXT' && ! str_contains($header['text'] ?? '', '{{')),
                ];
            })->sortBy('name')->values()->all();
        });
    }

    protected static function send(string $to, array $message, ?string $replyTo = null): array
    {
        $payload = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => static::number($to)] + $message;
        if ($replyTo) {
            $payload['context'] = ['message_id' => $replyTo];
        }

        return static::result(static::client()->post(static::url('messages'), $payload));
    }

    protected static function client(): PendingRequest
    {
        if (! static::configured()) {
            throw new RuntimeException('WhatsApp is not set up: enter the phone number ID and access token in Settings.');
        }

        return Http::withToken(config('services.whatsapp.token'))->acceptJson()->timeout(30);
    }

    protected static function graph(string $path): string
    {
        return 'https://graph.facebook.com/'.(config('services.whatsapp.version') ?: 'v21.0').'/'.$path;
    }

    protected static function url(string $edge): string
    {
        return static::graph(config('services.whatsapp.phone_number_id').'/'.$edge);
    }

    protected static function result(Response $response): array
    {
        if ($response->failed()) {
            $error = $response->json('error');
            $text = $error['error_data']['details'] ?? $error['message'] ?? ($response->status().' '.$response->reason());
            throw new RuntimeException('WhatsApp said: '.$text);
        }

        return $response->json() ?? [];
    }
}
