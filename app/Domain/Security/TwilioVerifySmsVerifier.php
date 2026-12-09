<?php

declare(strict_types=1);

namespace App\Domain\Security;

use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Throwable;

/**
 * Twilio Verify API (https://www.twilio.com/docs/verify/api). Twilio generates,
 * sends, expires and rate-limits the codes; we never store them.
 */
final class TwilioVerifySmsVerifier implements SmsVerifier
{
    public function __construct(
        private readonly Http $http,
        private readonly string $accountSid,
        private readonly string $authToken,
        private readonly string $serviceSid,
    ) {}

    public function send(string $phoneE164): void
    {
        try {
            $response = $this->client()->asForm()->post($this->url('Verifications'), ['To' => $phoneE164, 'Channel' => 'sms']);
        } catch (Throwable $e) {
            throw new SmsDeliveryFailed('Could not reach the SMS provider.', previous: $e);
        }

        if ($response->failed()) {
            report(new SmsDeliveryFailed('Twilio Verify send failed with HTTP '.$response->status()));

            throw new SmsDeliveryFailed('We could not send a code to that number.');
        }
    }

    public function check(string $phoneE164, string $code): bool
    {
        try {
            $response = $this->client()->asForm()->post($this->url('VerificationCheck'), ['To' => $phoneE164, 'Code' => $code]);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return $response->successful() && $response->json('status') === 'approved';
    }

    private function client(): PendingRequest
    {
        return $this->http->withBasicAuth($this->accountSid, $this->authToken)->timeout(8)->retry(2, 200, throw: false);
    }

    private function url(string $resource): string
    {
        return "https://verify.twilio.com/v2/Services/{$this->serviceSid}/{$resource}";
    }
}
