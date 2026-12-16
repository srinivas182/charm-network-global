<?php

declare(strict_types=1);

namespace App\Domain\Comms;

use App\Domain\Members\Member;
use App\Domain\Sites\ClaimChecker;
use App\Models\User;
use App\Notifications\EventReminder;
use App\Notifications\EventUpdate;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Events: CNG events for everyone, and leader events for their own team (5 levels). A leader's first
 * event, or wording the checker flags, waits for staff. The meeting link is shown only after signing up.
 */
final class Events
{
    public function __construct(
        private readonly CommsSettings $settings,
        private readonly ClaimChecker $checker,
        private readonly AuditLogger $audit,
        private readonly Broadcasts $broadcasts,
    ) {}

    /** @param  array<string, mixed>  $input */
    public function create(?Member $host, ?User $staff, array $input): Event
    {
        if ($host !== null && ($why = $this->broadcasts->cannot($host, hosting: true)) !== null) {
            throw new InvalidArgumentException($why);
        }
        $kind = in_array($input['kind'] ?? null, ['online', 'in_person'], true) ? (string) $input['kind'] : throw new InvalidArgumentException('Choose online or in person.');
        if ($host !== null && $kind === 'in_person' && ! $this->settings->get()['leader_in_person']) {
            throw new InvalidArgumentException('In-person events are hosted by CNG only.');
        }
        $starts = CarbonImmutable::parse((string) ($input['starts_at'] ?? ''))->utc();
        if ($starts->lt(now()->addMinutes(30))) {
            throw new InvalidArgumentException('Pick a start time at least 30 minutes from now.');
        }
        $url = trim((string) ($input['meeting_url'] ?? ''));
        if ($kind === 'online' && (filter_var($url, FILTER_VALIDATE_URL) === false || ! str_starts_with($url, 'https://'))) {
            throw new InvalidArgumentException('Add the meeting link (it must start with https://).');
        }
        $address = trim((string) ($input['address'] ?? ''));
        if ($kind === 'in_person' && mb_strlen($address) < 8) {
            throw new InvalidArgumentException('Add the address of the event.');
        }

        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 120);
        $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 4000);
        if (mb_strlen($title) < 4 || mb_strlen($description) < 10) {
            throw new InvalidArgumentException('Give the event a title and a short description.');
        }
        // A double click (or a resent form) returns the event already created instead of a duplicate.
        [$hostColumn, $hostId] = $host !== null ? ['host_member_id', $host->id] : ['host_user_id', $staff?->id];
        $lock = Cache::lock('event-create:'.$hostColumn.':'.$hostId, 10);
        $lock->block(5);
        try {
            $same = Event::query()->where('title', $title)->where('description', $description)->where('starts_at', $starts)
                ->where($hostColumn, $hostId)
                ->where('created_at', '>', now()->subMinutes(10))->first();
            if ($same !== null) {
                return $same;
            }

            return $this->store($host, $staff, $input, $kind, $starts, $url, $address, $title, $description);
        } finally {
            $lock->release();
        }
    }

    /** @param  array<string, mixed>  $input */
    private function store(?Member $host, ?User $staff, array $input, string $kind, CarbonImmutable $starts, string $url, string $address, string $title, string $description): Event
    {
        $flags = $this->checker->check(['title' => $title, 'description' => $description]);
        $first = $host !== null && ! Event::query()->where('host_member_id', $host->id)->where('status', Event::PUBLISHED)->exists();

        $event = Event::create([
            'host_member_id' => $host?->id, 'host_user_id' => $staff?->id, 'title' => $title, 'description' => $description,
            'language' => ($input['language'] ?? 'en') === 'es' ? 'es' : 'en', 'kind' => $kind,
            'meeting_url' => $kind === 'online' ? $url : null, 'address' => $kind === 'in_person' ? mb_substr($address, 0, 255) : null,
            'starts_at' => $starts, 'minutes' => max(15, min(480, (int) ($input['minutes'] ?? 60))),
            'capacity' => empty($input['capacity']) ? null : max(1, min(100000, (int) $input['capacity'])),
            'status' => $host !== null && ($first || $flags !== []) ? Event::PENDING : Event::PUBLISHED,
            'flags' => $flags, 'checkin_code' => strtoupper(Str::random(6)),
        ]);
        if ($staff !== null) {
            $this->audit->record('comms.event_created', $event, 'CNG event', ['starts_at' => $starts->toIso8601String()], $staff);
        }

        return $event;
    }

    /**
     * Events a member can see: CNG events, events hosted by their upline within 5 levels, and their own.
     *
     * @return Builder<Event>
     */
    public function visibleTo(Member $member): Builder
    {
        $uplines = DB::table('genealogy_closure')->where('descendant_id', $member->id)->whereBetween('depth', [1, 5])->pluck('ancestor_id');

        return Event::query()->where(fn ($q) => $q->where('status', Event::PUBLISHED)->orWhere(fn ($o) => $o->where('host_member_id', $member->id)->whereIn('status', [Event::PENDING, Event::REJECTED])))
            ->where(fn ($q) => $q->whereNull('host_member_id')->orWhere('host_member_id', $member->id)->orWhereIn('host_member_id', $uplines));
    }

    /**
     * Who may open an event page: anyone it is visible to, its host whatever its status, and people who had
     * signed up for it once it is cancelled (their alert links to it), so they see "Cancelled" rather than an error.
     */
    public function canSee(Member $member, Event $event): bool
    {
        if ($event->host_member_id === $member->id) {
            return true;
        }
        if ($event->status === Event::CANCELLED) {
            return DB::table('event_rsvps')->where(['event_id' => $event->id, 'member_id' => $member->id])->exists();
        }

        return $this->visibleTo($member)->whereKey($event->id)->exists();
    }

    public function rsvp(Member $member, Event $event, bool $going): void
    {
        if (! $this->canSee($member, $event) || $event->status !== Event::PUBLISHED) {
            throw new InvalidArgumentException('This event is not open.');
        }
        if ($event->endsAt()->isPast()) {
            throw new InvalidArgumentException('This event has finished.');
        }
        if ($going && $event->capacity !== null) {
            $taken = DB::table('event_rsvps')->where('event_id', $event->id)->where('status', 'going')->where('member_id', '!=', $member->id)->count();
            if ($taken >= $event->capacity) {
                throw new InvalidArgumentException('This event is full.');
            }
        }
        DB::table('event_rsvps')->upsert([['event_id' => $event->id, 'member_id' => $member->id, 'status' => $going ? 'going' : 'cancelled', 'created_at' => now(), 'updated_at' => now()]],
            ['event_id', 'member_id'], ['status' => $going ? 'going' : 'cancelled', 'updated_at' => now()]);
    }

    public function checkIn(Member $member, Event $event, string $code): void
    {
        $rsvp = DB::table('event_rsvps')->where(['event_id' => $event->id, 'member_id' => $member->id, 'status' => 'going'])->first();
        if ($rsvp === null) {
            throw new InvalidArgumentException('Sign up for the event first.');
        }
        if (now()->lt($event->starts_at->subMinutes(15)) || now()->gt($event->endsAt()->addHour())) {
            throw new InvalidArgumentException('Check-in opens 15 minutes before the event and closes an hour after it ends.');
        }
        if (! hash_equals($event->checkin_code, strtoupper(trim($code)))) {
            throw new InvalidArgumentException('That code is not right. Ask the host for the check-in code.');
        }
        DB::table('event_rsvps')->where('id', $rsvp->id)->update(['attended_at' => DB::raw('COALESCE(attended_at, CURRENT_TIMESTAMP)'), 'updated_at' => now()]);
    }

    public function setReplay(Event $event, string $url): void
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! str_starts_with($url, 'https://')) {
            throw new InvalidArgumentException('The replay link must start with https://.');
        }
        $event->forceFill(['replay_url' => mb_substr($url, 0, 255)])->save();
        $this->tell($event, 'The replay is ready.');
    }

    public function cancel(Event $event, string $reason, ?User $staff): void
    {
        $event->forceFill(['status' => Event::CANCELLED, 'review_note' => $reason])->save();
        if ($staff !== null) {
            $this->audit->record('comms.event_cancelled', $event, $reason, [], $staff);
        }
        $this->tell($event, 'This event has been cancelled. '.$reason);
    }

    public function approve(Event $event, string $reason, User $staff): void
    {
        if ($event->status !== Event::PENDING) {
            throw new InvalidArgumentException('This event has already been handled.');
        }
        $event->forceFill(['status' => Event::PUBLISHED, 'review_note' => $reason])->save();
        $this->audit->record('comms.event_approved', $event, $reason, [], $staff);
    }

    public function reject(Event $event, string $reason, User $staff): void
    {
        if ($event->status !== Event::PENDING) {
            throw new InvalidArgumentException('This event has already been handled.');
        }
        $event->forceFill(['status' => Event::REJECTED, 'review_note' => $reason])->save();
        $this->audit->record('comms.event_rejected', $event, $reason, [], $staff);
    }

    /**
     * Reminders a day and an hour before, once each.
     *
     * @return array{day: int, hour: int}
     */
    public function remind(): array
    {
        $out = ['day' => 0, 'hour' => 0];
        $soon = Event::query()->where('status', Event::PUBLISHED)->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDay())->get();
        foreach ($soon as $event) {
            $which = $event->starts_at->lte(now()->addHour()) ? 'hour' : 'day';
            $column = $which === 'hour' ? 'reminded_hour_at' : 'reminded_day_at';
            $rsvps = DB::table('event_rsvps')->join('members', 'members.id', '=', 'event_rsvps.member_id')
                ->where('event_id', $event->id)->where('event_rsvps.status', 'going')->whereNull($column)->get(['event_rsvps.id', 'members.user_id']);
            foreach (User::query()->whereIn('id', $rsvps->pluck('user_id'))->get() as $user) {
                $user->notify(new EventReminder($event->id, $event->title, $event->starts_at->toIso8601String(), $which));
            }
            DB::table('event_rsvps')->whereIn('id', $rsvps->pluck('id'))->update([$column => now()]);
            $out[$which] += $rsvps->count();
        }

        return $out;
    }

    /** A calendar file. The meeting link is included only for people who signed up. */
    public function ics(Event $event, bool $withLink): string
    {
        $esc = fn (string $t): string => str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $t);
        $where = $event->kind === 'in_person' ? (string) $event->address : ($withLink ? (string) $event->meeting_url : 'Online (link in the back office after you sign up)');
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Charm Network Global//Events//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:event-'.$event->id.'@'.parse_url((string) config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$event->starts_at->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$event->endsAt()->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.$esc($event->title),
            'DESCRIPTION:'.$esc(mb_substr($event->description, 0, 1000)),
            'LOCATION:'.$esc($where),
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return implode("\r\n", $lines)."\r\n";
    }

    private function tell(Event $event, string $message): void
    {
        $users = User::query()->whereIn('id', DB::table('event_rsvps')->join('members', 'members.id', '=', 'event_rsvps.member_id')
            ->where('event_id', $event->id)->where('event_rsvps.status', 'going')->select('members.user_id'))->get();
        foreach ($users as $u) {
            $u->notify(new EventUpdate($event->id, $event->title, $message));
        }
    }
}
