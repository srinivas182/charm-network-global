<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Marketing\Consent;
use App\Domain\Marketing\Consents;
use App\Domain\Marketing\MailchimpClient;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Mailchimp unsubscribes and cleaned addresses. Mailchimp does not sign webhooks, so the
 * address carries a private code made from the saved webhook secret. Mailchimp checks the
 * address with a GET first, which simply answers OK.
 */
final class MailchimpWebhookController
{
    public function __invoke(Request $request, string $token, MailchimpClient $mailchimp, Consents $consents): Response
    {
        $expected = $mailchimp->webhookToken();

        if ($expected === null || ! hash_equals($expected, $token)) {
            return response('Not found', 404);
        }

        if ($request->isMethod('get')) {
            return response('OK');
        }

        if (in_array($request->input('type'), ['unsubscribe', 'cleaned'], true)) {
            $email = mb_strtolower((string) $request->input('data.email'));

            foreach (User::query()->whereRaw('LOWER(email) = ?', [$email])->get() as $user) {
                $consents->set($user, Consent::EMAIL, false, 'mailchimp');
            }
        }

        return response('OK');
    }
}
