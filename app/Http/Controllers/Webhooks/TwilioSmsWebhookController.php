<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Marketing\Consents;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Inbound texts to a CNG Twilio number. A STOP-type reply opts the sender out of marketing
 * texts immediately (the rule allows up to 10 business days). Signature-checked with the
 * Twilio auth token (X-Twilio-Signature).
 */
final class TwilioSmsWebhookController
{
    public function __invoke(Request $request, IntegrationVault $vault, Consents $consents): Response
    {
        $token = $vault->config(Provider::Twilio)?->get('auth_token') ?: (string) config('services.twilio.auth_token');
        $params = $request->request->all();
        ksort($params);
        $data = $request->fullUrl();

        foreach ($params as $key => $value) {
            $data .= $key.(is_array($value) ? '' : (string) $value);
        }

        $expected = base64_encode(hash_hmac('sha1', $data, $token, true));

        if ($token === '' || ! hash_equals($expected, (string) $request->header('X-Twilio-Signature'))) {
            return response('Invalid signature', 401);
        }

        $consents->inboundText((string) $request->input('From'), (string) $request->input('Body'));

        // Empty TwiML: Twilio's own STOP handling sends the carrier-required reply.
        return response('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 200, ['Content-Type' => 'text/xml']);
    }
}
