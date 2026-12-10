<?php

declare(strict_types=1);

namespace App\Domain\Comms;

use App\Domain\Members\Member;
use App\Domain\Sites\ClaimChecker;
use App\Jobs\DeliverBroadcast;
use App\Models\User;
use App\Notifications\BroadcastReceived;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Team broadcasts and company announcements. Leaders reach only their own team; wording is checked
 * for claims (flagged messages wait for staff); members can mute a leader; staff can remove any message.
 */
final class Broadcasts
{
    public function __construct(private readonly CommsSettings $settings, private readonly ClaimChecker $checker, private readonly AuditLogger $audit) {}

    /** Why the member cannot message their team (or, for $hosting, host events) yet; null when they can. */
    public function cannot(Member $member, bool $hosting = false): ?string
    {
        $min = $this->settings->get()['min_directs'];
        if (! $member->canSponsor()) {
            return $hosting ? __('Your account cannot host events.') : __('Your account cannot send team messages.');
        }
        if ($min > 0 && Member::query()->where('sponsor_id', $member->id)->count() < $min) {
            return $hosting
                ? __('Hosting events opens once you have :count personal enrollee(s).', ['count' => $min])
                : __('Team messages open once you have :count personal enrollee(s).', ['count' => $min]);
        }

        return null;
    }

    /** @param  array{scope: string, segment: string, subject: array<string, string>, body: array<string, string>, send_at?: string|null}  $input */
    public function compose(?Member $sender, ?User $staff, array $input): Broadcast
    {
        if ($sender !== null) {
            if (($why = $this->cannot($sender)) !== null) {
                throw new InvalidArgumentException($why);
            }
            $limit = $this->settings->get()['weekly_limit'];
            $recent = Broadcast::query()->where('sender_member_id', $sender->id)->where('created_at', '>=', now()->subDays(7))
                ->whereNotIn('status', [Broadcast::REJECTED, Broadcast::REMOVED])->count();
            if ($recent >= $limit) {
                throw new InvalidArgumentException(__('You can send :count team messages a week. Try again in a few days.', ['count' => $limit]));
            }
        }

        $subject = self::texts($input['subject'], 120, 'subject');
        $body = self::texts($input['body'], 2000, 'message');
        $audience = Audience::query($sender, $input['scope'], $input['segment'])->count();
        if ($audience === 0) {
            throw new InvalidArgumentException('Nobody matches that choice yet.');
        }

        $texts = [];
        foreach (['en', 'es'] as $l) {
            $texts["subject.{$l}"] = $subject[$l];
            $texts["message.{$l}"] = $body[$l];
        }
        $flags = $this->checker->check(array_filter($texts));
        $sendAt = $sender === null && ! empty($input['send_at']) ? CarbonImmutable::parse((string) $input['send_at']) : null;
        if ($sendAt !== null && $sendAt->isPast()) {
            throw new InvalidArgumentException('Pick a time in the future, or leave it empty to send now.');
        }

        $broadcast = Broadcast::create([
            'sender_member_id' => $sender?->id, 'sender_user_id' => $staff?->id, 'scope' => $input['scope'], 'segment' => $input['segment'],
            'subject' => $subject, 'body' => $body, 'flags' => $flags,
            'status' => $sender !== null && $flags !== [] ? Broadcast::PENDING : ($sendAt !== null ? Broadcast::SCHEDULED : Broadcast::SENT),
            'send_at' => $sendAt,
        ]);

        if ($staff !== null) {
            $this->audit->record('comms.announcement_created', $broadcast, 'Announcement', ['scope' => $input['scope'], 'segment' => $input['segment'], 'send_at' => $sendAt?->toIso8601String()], $staff);
        }
        if ($broadcast->status === Broadcast::SENT) {
            DeliverBroadcast::dispatch($broadcast->id)->afterCommit();
        }

        return $broadcast;
    }

    /** Creates the inbox entries and alerts. Muted leaders are skipped. Safe to run twice. */
    public function deliver(Broadcast $broadcast): int
    {
        $muted = $broadcast->sender_member_id === null ? collect()
            : DB::table('broadcast_mutes')->where('muted_member_id', $broadcast->sender_member_id)->pluck('member_id');
        $sender = $broadcast->sender()->with('user:id,name')->first();
        $from = $sender === null ? 'Charm Network Global' : $sender->user->name;
        $count = 0;

        Audience::query($sender, $broadcast->scope, $broadcast->segment)->whereNotIn('id', $muted)->with('user')
            ->chunkById(500, function ($members) use ($broadcast, $from, &$count): void {
                $rows = $members->map(fn (Member $m): array => ['broadcast_id' => $broadcast->id, 'member_id' => $m->id])->all();
                $inserted = DB::table('broadcast_recipients')->insertOrIgnore($rows);
                $count += $inserted;
                foreach ($members as $m) {
                    $m->user->notify(new BroadcastReceived($from, Broadcast::pick($broadcast->subject, $m->user->locale ?? 'en'), $broadcast->id));
                }
            });

        $broadcast->forceFill(['status' => Broadcast::SENT, 'sent_at' => $broadcast->sent_at ?? now(),
            'recipients' => DB::table('broadcast_recipients')->where('broadcast_id', $broadcast->id)->count()])->save();

        return $count;
    }

    /** Sends announcements whose time has come. */
    public function sendDue(): int
    {
        $n = 0;
        foreach (Broadcast::query()->where('status', Broadcast::SCHEDULED)->where('send_at', '<=', now())->get() as $b) {
            $b->forceFill(['status' => Broadcast::SENT])->save();
            DeliverBroadcast::dispatch($b->id);
            $n++;
        }

        return $n;
    }

    public function approve(Broadcast $b, string $reason, User $staff): void
    {
        $this->assertStatus($b, Broadcast::PENDING);
        $b->forceFill(['status' => Broadcast::SENT, 'review_note' => $reason])->save();
        $this->audit->record('comms.broadcast_approved', $b, $reason, [], $staff);
        DeliverBroadcast::dispatch($b->id)->afterCommit();
    }

    public function reject(Broadcast $b, string $reason, User $staff): void
    {
        $this->assertStatus($b, Broadcast::PENDING);
        $b->forceFill(['status' => Broadcast::REJECTED, 'review_note' => $reason])->save();
        $this->audit->record('comms.broadcast_rejected', $b, $reason, [], $staff);
    }

    /** Takes a sent message out of every inbox. */
    public function remove(Broadcast $b, string $reason, User $staff): void
    {
        $b->forceFill(['status' => Broadcast::REMOVED, 'review_note' => $reason])->save();
        $this->audit->record('comms.broadcast_removed', $b, $reason, ['recipients' => $b->recipients], $staff);
    }

    public function mute(Member $member, int $leaderId, bool $mute): void
    {
        if ($mute) {
            DB::table('broadcast_mutes')->insertOrIgnore(['member_id' => $member->id, 'muted_member_id' => $leaderId, 'created_at' => now()]);
        } else {
            DB::table('broadcast_mutes')->where(['member_id' => $member->id, 'muted_member_id' => $leaderId])->delete();
        }
    }

    public function markRead(Member $member, int $broadcastId): void
    {
        DB::table('broadcast_recipients')->where(['broadcast_id' => $broadcastId, 'member_id' => $member->id])->whereNull('read_at')->update(['read_at' => now()]);
    }

    /** @return array<string, string> */
    private static function texts(mixed $input, int $max, string $what): array
    {
        $in = is_array($input) ? $input : [];
        $out = [];
        foreach (['en', 'es'] as $l) {
            $out[$l] = mb_substr(trim((string) preg_replace('/[^\P{C}\n]/u', '', is_scalar($in[$l] ?? null) ? (string) $in[$l] : '')), 0, $max);
        }
        if ($out['en'] === '' && $out['es'] === '') {
            throw new InvalidArgumentException($what === 'subject' ? __('Write a subject.') : __('Write a message.'));
        }

        return $out;
    }

    private function assertStatus(Broadcast $b, string $status): void
    {
        if ($b->status !== $status) {
            throw new InvalidArgumentException('This message has already been handled.');
        }
    }
}
