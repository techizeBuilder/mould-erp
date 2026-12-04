<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Support\WhatsAppChat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Meta's WhatsApp webhook (public, no login): GET is the one-time check when the webhook is added in Meta;
 * POST brings new messages and the sent / delivered / read status of messages we sent.
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request)
    {
        $token = (string) config('services.whatsapp.verify_token');

        if ($request->query('hub_mode') === 'subscribe' && $token !== '' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Verify token does not match', 403);
    }

    public function receive(Request $request)
    {
        // With the app secret set, only accept calls signed by Meta.
        $secret = (string) config('services.whatsapp.app_secret');
        if ($secret !== '') {
            $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
            if (! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
                Log::warning('WhatsApp webhook: bad signature, ignored.');

                return response('Bad signature', 401);
            }
        }

        try {
            WhatsAppChat::receive($request->json()->all());
        } catch (Throwable $e) {
            // Answer 200 anyway, or Meta keeps retrying the same call; the error is in the log.
            Log::error('WhatsApp webhook failed: '.$e->getMessage(), ['exception' => $e]);
        }

        return response('OK', 200);
    }
}
