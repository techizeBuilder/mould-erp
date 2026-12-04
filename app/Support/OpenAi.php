<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Calls the OpenAI API with the key and model from Administration → Settings. */
class OpenAi
{
    public static function configured(): bool
    {
        return filled(config('services.openai.key'));
    }

    public static function enabled(): bool
    {
        return (bool) config('services.openai.enabled') && static::configured();
    }

    /** One reply to a prompt. The company's business description is given as background. */
    public static function ask(string $prompt, ?string $instructions = null, int $maxTokens = 500): string
    {
        $about = trim(config('company.name').'. '.config('company.description'));
        $response = static::client()->post('https://api.openai.com/v1/chat/completions', [
            'model' => config('services.openai.model') ?: 'gpt-4o-mini',
            'max_tokens' => $maxTokens,
            'messages' => [
                ['role' => 'system', 'content' => trim(($instructions ?? 'You help the staff of this business.')."\nAbout the business: ".$about)],
                ['role' => 'user', 'content' => $prompt],
            ],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('OpenAI said: '.($response->json('error.message') ?? $response->status().' '.$response->reason()));
        }

        return trim((string) $response->json('choices.0.message.content'));
    }

    /**
     * Reads an image and answers with a JSON object, as asked in $prompt.
     *
     * @return array<string, mixed>
     */
    public static function readImage(string $bytes, string $mime, string $prompt, int $maxTokens = 1500): array
    {
        $response = static::client()->timeout(90)->post('https://api.openai.com/v1/chat/completions', [
            'model' => config('services.openai.model') ?: 'gpt-4o-mini',
            'max_tokens' => $maxTokens,
            'temperature' => 0,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => 'You read photos of business documents exactly as printed and reply only with JSON. Never guess: use null for anything you cannot read clearly.'],
                ['role' => 'user', 'content' => [
                    ['type' => 'text', 'text' => $prompt],
                    ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$mime.';base64,'.base64_encode($bytes), 'detail' => 'high']],
                ]],
            ],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('OpenAI said: '.($response->json('error.message') ?? $response->status().' '.$response->reason()));
        }

        $json = json_decode((string) $response->json('choices.0.message.content'), true);
        if (! is_array($json)) {
            throw new RuntimeException('OpenAI did not reply with readable details.');
        }

        return $json;
    }

    protected static function client(): \Illuminate\Http\Client\PendingRequest
    {
        if (! static::configured()) {
            throw new RuntimeException('OpenAI is not set up: enter the API key in Settings.');
        }

        return Http::withToken(config('services.openai.key'))->acceptJson()->timeout(30)
            ->withHeaders(array_filter(['OpenAI-Organization' => config('services.openai.organization')]));
    }
}
