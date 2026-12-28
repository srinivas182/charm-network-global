<?php

declare(strict_types=1);

namespace App\Domain\Marketing;

use App\Domain\Alerts\AlertPreferences;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use InvalidArgumentException;

/**
 * Marketing consent for SMS (TCPA) and email. Sign-in and confirmation codes, receipts and
 * account notices are not marketing and never depend on these. Every change is a new row
 * with the exact wording shown, so CNG can prove what each person agreed to and when.
 */
final class Consents
{
    /** The wording members agree to. Changing it here records the new wording on new consents. */
    public const WORDING = [
        Consent::SMS => 'Yes, Charm Network Global may text me news, offers, and team updates at the mobile number on my account. Messages may be sent by automated means. Consent is not a condition of purchase. Message and data rates may apply; frequency varies. Reply STOP to opt out, HELP for help.',
        Consent::EMAIL => 'Yes, Charm Network Global may email me news, offers, and team updates. I can unsubscribe at any time from any email or from Security & privacy.',
    ];

    /** The exact optional boxes on the join form (D1 step 3). */
    public const JOIN_WORDING = [
        Consent::SMS => 'Text me news, offers, and team updates. Automated texts; consent is not a condition of purchase; message and data rates may apply. Reply STOP to opt out. (Optional)',
        Consent::EMAIL => 'Email me news, offers, and team updates. Unsubscribe any time. (Optional)',
    ];

    /** Replies honoured as an opt-out (FCC: stop, quit, end, revoke, opt out, cancel, unsubscribe). */
    public const STOP_WORDS = ['STOP', 'QUIT', 'END', 'REVOKE', 'OPT OUT', 'OPTOUT', 'CANCEL', 'UNSUBSCRIBE', 'STOPALL'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function allows(User $user, string $channel): bool
    {
        return (bool) $this->latest($user, $channel)?->granted;
    }

    public function latest(User $user, string $channel): ?Consent
    {
        return Consent::query()->where(['user_id' => $user->id, 'channel' => $channel])->latest('id')->first();
    }

    /** @return array<string, array{granted: bool, at: string|null, source: string|null}> */
    public function summary(User $user): array
    {
        $out = [];

        foreach (Consent::CHANNELS as $channel) {
            $row = $this->latest($user, $channel);
            $out[$channel] = ['granted' => (bool) $row?->granted, 'at' => $row?->created_at->toIso8601String(), 'source' => $row?->source];
        }

        return $out;
    }

    /**
     * Records a decision. Returns false when nothing changed.
     *
     * @param  array{ip?: string|null, user_agent?: string|null, actor?: User|null}  $context
     */
    public function set(User $user, string $channel, bool $granted, string $source, array $context = []): bool
    {
        if (! in_array($channel, Consent::CHANNELS, true)) {
            throw new InvalidArgumentException('Unknown consent channel.');
        }

        if ($granted && $channel === Consent::SMS && $user->phone_e164 === null) {
            throw new InvalidArgumentException('Add a mobile number before agreeing to texts.');
        }

        if ($this->latest($user, $channel)?->granted === $granted) {
            return false;
        }

        Consent::create([
            'user_id' => $user->id,
            'channel' => $channel,
            'granted' => $granted,
            'wording' => $granted ? self::WORDING[$channel] : null,
            'source' => $source,
            'ip' => $context['ip'] ?? null,
            'user_agent' => isset($context['user_agent']) ? substr($context['user_agent'], 0, 255) : null,
        ]);
        $this->audit->record($granted ? 'consent.granted' : 'consent.revoked', $user, null, ['channel' => $channel, 'source' => $source], $context['actor'] ?? null);

        if ($channel === Consent::EMAIL) {
            SyncMailchimpMember::dispatch($user->id);
        }

        return true;
    }

    /**
     * Optional marketing boxes ticked at join (both unticked by default).
     *
     * @param  array{ip?: string|null, user_agent?: string|null}  $context
     */
    public function recordAtJoin(User $user, bool $sms, bool $email, array $context): void
    {
        foreach ([Consent::SMS => $sms, Consent::EMAIL => $email] as $channel => $granted) {
            if (! $granted) {
                continue;
            }

            Consent::create([
                'user_id' => $user->id,
                'channel' => $channel,
                'granted' => true,
                'wording' => self::JOIN_WORDING[$channel],
                'source' => 'join',
                'ip' => $context['ip'] ?? null,
                'user_agent' => isset($context['user_agent']) ? substr((string) $context['user_agent'], 0, 255) : null,
            ]);

            if ($channel === Consent::EMAIL) {
                SyncMailchimpMember::dispatch($user->id)->afterCommit();
            }
        }
    }

    /** An inbound text: a STOP word opts the sender out of marketing texts at once. */
    public function inboundText(string $fromE164, string $body): bool
    {
        $word = strtoupper(trim(preg_replace('/\s+/', ' ', $body) ?? ''));

        if (! in_array($word, self::STOP_WORDS, true)) {
            return false;
        }

        $changed = false;

        foreach (User::query()->where('phone_e164', $fromE164)->get() as $user) {
            $changed = $this->set($user, Consent::SMS, false, 'sms_reply') || $changed;
            app(AlertPreferences::class)->stopTexts($user); // STOP ends account texts too
            $changed = true;
        }

        return $changed;
    }
}
