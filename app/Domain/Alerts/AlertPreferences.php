<?php

declare(strict_types=1);

namespace App\Domain\Alerts;

use App\Domain\Marketing\Consent;
use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use NotificationChannels\WebPush\WebPushChannel;

/** Each person's alert choices, with sensible defaults, and the channels an alert goes out on. */
final class AlertPreferences
{
    /** @return array<string, array{label: string, hint: string, email: bool, sms: bool, push: bool, required: bool}> */
    public function for(User $user): array
    {
        $saved = AlertPreference::query()->where('user_id', $user->id)->get()->keyBy('type');
        $textsAllowed = $this->textsAllowed($user);
        $out = [];

        foreach (AlertType::ALL as $type => $default) {
            /** @var AlertPreference|null $row */
            $row = $saved->get($type);
            $out[$type] = [
                'label' => __($default['label']),
                'hint' => __($default['hint']),
                'email' => $default['required'] ? true : ($row->email ?? $default['email']),
                'sms' => $textsAllowed && ($row->sms ?? $default['sms']),
                'push' => $row->push ?? $default['push'],
                'required' => $default['required'],
            ];
        }

        return $out;
    }

    public function set(User $user, string $type, string $channel, bool $on): void
    {
        if (! isset(AlertType::ALL[$type]) || ! in_array($channel, ['email', 'sms', 'push'], true)) {
            throw new InvalidArgumentException(__('Unknown alert.'));
        }

        if ($channel === 'email' && AlertType::ALL[$type]['required'] && ! $on) {
            throw new InvalidArgumentException(__('This alert is always emailed so you never miss a charge or a failed payment.'));
        }

        if ($channel === 'sms' && $on && ! $this->textsAllowed($user)) {
            throw new InvalidArgumentException(__('Texts need a verified mobile and your agreement to account texts.'));
        }

        $current = $this->for($user)[$type];
        AlertPreference::query()->updateOrCreate(['user_id' => $user->id, 'type' => $type], [
            'email' => $channel === 'email' ? $on : $current['email'],
            'sms' => $channel === 'sms' ? $on : $current['sms'],
            'push' => $channel === 'push' ? $on : $current['push'],
        ]);
    }

    /** Switches every text alert off: a STOP reply, or the member turning account texts off on D13. */
    public function stopTexts(User $user, string $source = 'sms_reply', ?string $ip = null): void
    {
        foreach (array_keys(AlertType::ALL) as $type) {
            $current = $this->for($user)[$type];
            AlertPreference::query()->updateOrCreate(['user_id' => $user->id, 'type' => $type], ['email' => $current['email'], 'sms' => false, 'push' => $current['push']]);
        }

        // Recorded, never deleted: the agreement stays as history and this row withdraws it.
        Consent::create(['user_id' => $user->id, 'channel' => self::SMS_ALERTS, 'granted' => false, 'source' => $source, 'ip' => $ip]);
    }

    /** Account texts need a verified mobile and the account-texts agreement (join step 3, or D13). */
    public function textsAllowed(User $user): bool
    {
        if ($user->phone_e164 === null || $user->phone_verified_at === null) {
            return false;
        }

        $latest = Consent::query()->where(['user_id' => $user->id, 'channel' => self::SMS_ALERTS])->latest('id')->first();

        return $latest !== null ? $latest->granted
            : DB::table('agreement_acceptances')->where(['user_id' => $user->id, 'document' => 'sms_consent'])->exists();
    }

    public const SMS_ALERTS = 'sms_alerts';

    public const TEXTS_WORDING = 'Yes, Charm Network Global may text me account alerts (payments, payouts, my team, and my cycle) at my mobile number. Message and data rates may apply; frequency varies. Reply STOP to opt out, HELP for help.';

    public function allowTexts(User $user, bool $on, ?string $ip): void
    {
        Consent::create(['user_id' => $user->id, 'channel' => self::SMS_ALERTS, 'granted' => $on, 'wording' => $on ? self::TEXTS_WORDING : null, 'source' => 'settings', 'ip' => $ip]);
    }

    /** @return list<string> notification channels, in-app first */
    public function channels(object $notifiable, string $type): array
    {
        if (! $notifiable instanceof User) {
            return ['mail'];
        }

        $p = $this->for($notifiable)[$type] ?? null;

        if ($p === null) {
            return ['database', 'mail'];
        }

        return array_values(array_filter([
            'database',
            $p['email'] ? 'mail' : null,
            $p['sms'] ? SmsChannel::class : null,
            $p['push'] && WebPushReady::check() && $notifiable->pushSubscriptions()->exists() ? WebPushChannel::class : null,
        ]));
    }
}
