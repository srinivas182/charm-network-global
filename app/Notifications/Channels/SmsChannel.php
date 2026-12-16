<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Domain\Alerts\AlertPreferences;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Security\TwilioCredentials;
use App\Models\User;
use App\Notifications\AlertNotification;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Account texts through Twilio Programmable Messaging (a Messaging Service, MG…). Sent only to
 * members who agreed to account texts and have not replied STOP. Without a Messaging Service
 * saved on A15 the text is skipped (logged); the in-app and email alerts still go out.
 */
final class SmsChannel
{
    public function __construct(private readonly Http $http, private readonly IntegrationVault $vault, private readonly AlertPreferences $prefs) {}

    public function send(object $notifiable, AlertNotification $notification): void
    {
        if (! $notifiable instanceof User || ! $this->prefs->textsAllowed($notifiable)) {
            return;
        }

        $config = $this->vault->config(Provider::Twilio);
        $service = $config?->get('messaging_service_sid') ?? '';

        if ($config === null || $service === '') {
            Log::info('Text alert skipped: no Twilio Messaging Service saved.', ['type' => $notification->type()]);

            return;
        }

        $sid = $config->get('account_sid');
        $response = $this->http->asForm()->timeout(15)->withBasicAuth(...TwilioCredentials::for($config))
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'MessagingServiceSid' => $service,
                'To' => (string) $notifiable->phone_e164,
                'Body' => mb_substr($notification->toSms($notifiable), 0, 320),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Twilio refused the text ('.$response->status().').'); // the queue retries
        }
    }
}
