<?php

declare(strict_types=1);

namespace App\Domain\Marketing;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Pushes one person's email-marketing consent to Mailchimp. Never subscribes without consent. */
final class SyncMailchimpMember implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public readonly int $userId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function handle(MailchimpClient $mailchimp, Consents $consents): void
    {
        $user = User::query()->with('member')->find($this->userId);

        if ($user === null || $user->anonymized_at !== null || ! $mailchimp->isConfigured()) {
            return;
        }

        $subscribed = $consents->allows($user, Consent::EMAIL);
        $latest = $consents->latest($user, Consent::EMAIL);

        if ($latest === null) {
            return; // never asked: nothing to tell Mailchimp
        }

        [$first, $last] = array_pad(explode(' ', trim($user->name), 2), 2, '');
        $tags = ['cng', $user->member !== null ? 'member-'.$user->member->status : 'staff'];

        $mailchimp->upsert($user->email, $first, $last, $subscribed, $tags);
    }
}
