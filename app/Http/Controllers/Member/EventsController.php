<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Comms\Broadcasts;
use App\Domain\Comms\CommsSettings;
use App\Domain\Comms\Event;
use App\Domain\Comms\Events;
use App\Domain\Members\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** D22 · Events: sign up, add to calendar, check in, watch replays; leaders host for their team. */
final class EventsController
{
    use CurrentMember;

    public function __construct(private readonly Events $events) {}

    public function index(Request $request, CommsSettings $settings): Response
    {
        $member = $this->member($request);
        $mine = DB::table('event_rsvps')->where('member_id', $member->id)->get()->keyBy('event_id');
        $list = $this->events->visibleTo($member)->with('host.user:id,name')->where('starts_at', '>=', now()->subDays(60))->orderBy('starts_at')->get();
        $going = DB::table('event_rsvps')->whereIn('event_id', $list->pluck('id'))->where('status', 'going')->groupBy('event_id')->pluck(DB::raw('COUNT(*)'), 'event_id');
        $row = fn (Event $e): array => self::summary($e) + ['going' => ($mine[$e->id]->status ?? null) === 'going', 'attended' => ($mine[$e->id]->attended_at ?? null) !== null,
            'count' => (int) ($going[$e->id] ?? 0), 'mine' => $e->host_member_id === $member->id];

        return Inertia::render('events', [
            'upcoming' => $list->filter(fn (Event $e): bool => $e->endsAt()->isFuture() && $e->status === Event::PUBLISHED)->map($row)->values()->all(),
            'past' => $list->filter(fn (Event $e): bool => $e->endsAt()->isPast() && $e->status === Event::PUBLISHED)->reverse()->take(20)->map($row)->values()->all(),
            'hosting' => Event::query()->where('host_member_id', $member->id)->latest('starts_at')->limit(20)->get()->map(fn (Event $e): array => self::summary($e) + ['note' => $e->review_note])->all(),
            'canHost' => app(Broadcasts::class)->cannot($member) === null,
            'inPerson' => $settings->get()['leader_in_person'],
        ]);
    }

    public function show(Request $request, Event $event): Response|RedirectResponse
    {
        $member = $this->member($request);
        if (! $this->events->canSee($member, $event)) {
            // A link to an event that was cancelled or taken down: say so instead of an error page.
            return redirect()->route('member.events')->with('status', __('Could not open that event: it was cancelled or is no longer shared with you.'));
        }
        $event->load('host.user:id,name');
        $rsvp = DB::table('event_rsvps')->where(['event_id' => $event->id, 'member_id' => $member->id])->first();
        $going = ($rsvp->status ?? null) === 'going';
        $isHost = $event->host_member_id === $member->id;

        return Inertia::render('event', [
            'event' => self::summary($event) + [
                'description' => $event->description, 'address' => $event->address, 'meetingUrl' => $going || $isHost ? $event->meeting_url : null,
                'replay' => $event->replay_url, 'checkinCode' => $isHost ? $event->checkin_code : null, 'note' => $isHost ? $event->review_note : null,
                'count' => DB::table('event_rsvps')->where('event_id', $event->id)->where('status', 'going')->count(),
                'checkinOpen' => now()->between($event->starts_at->subMinutes(15), $event->endsAt()->addHour()),
            ],
            'going' => $going, 'attended' => ($rsvp->attended_at ?? null) !== null, 'isHost' => $isHost,
            // The host sees names and attendance only; never contact details.
            'attendees' => $isHost ? DB::table('event_rsvps')->join('members', 'members.id', '=', 'event_rsvps.member_id')->join('users', 'users.id', '=', 'members.user_id')
                ->where('event_id', $event->id)->where('event_rsvps.status', 'going')->orderBy('users.name')
                ->get(['members.id', 'users.name', 'event_rsvps.attended_at'])->map(fn ($r): array => ['id' => (int) $r->id, 'name' => (string) $r->name, 'attended' => $r->attended_at !== null])->all() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $event = $this->events->create($this->member($request), null, (array) $request->only(['title', 'description', 'language', 'kind', 'meeting_url', 'address', 'starts_at', 'minutes', 'capacity']));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['event' => __($e->getMessage())]);
        }

        return redirect()->route('member.events.show', $event)->with('status', $event->status === Event::PENDING
            ? __('Your event is waiting for a quick check by CNG. Your team will see it once it is approved.')
            : __('Your event is live for your team.'));
    }

    public function rsvp(Request $request, Event $event): RedirectResponse
    {
        return $this->attempt(fn () => $this->events->rsvp($this->member($request), $event, $request->boolean('going')), $request->boolean('going') ? __('You are signed up. We will remind you a day and an hour before.') : __('You are no longer signed up.'));
    }

    public function checkIn(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);

        return $this->attempt(fn () => $this->events->checkIn($this->member($request), $event, (string) $data['code']), __('Checked in. Enjoy the event!'));
    }

    public function calendar(Request $request, Event $event): HttpResponse
    {
        $member = $this->member($request);
        abort_unless($this->events->canSee($member, $event), 404);
        $going = DB::table('event_rsvps')->where(['event_id' => $event->id, 'member_id' => $member->id, 'status' => 'going'])->exists();

        return response($this->events->ics($event, $going || $event->host_member_id === $member->id), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="cng-event-'.$event->id.'.ics"',
        ]);
    }

    public function replay(Request $request, Event $event): RedirectResponse
    {
        $this->hostOnly($request, $event);
        $data = $request->validate(['replay_url' => ['required', 'string', 'max:255']]);

        return $this->attempt(fn () => $this->events->setReplay($event, (string) $data['replay_url']), __('Replay link saved. People who signed up have been told.'));
    }

    public function cancel(Request $request, Event $event): RedirectResponse
    {
        $this->hostOnly($request, $event);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);
        $this->events->cancel($event, (string) $data['reason'], null);

        return redirect()->route('member.events')->with('status', __('Event cancelled. People who signed up have been told.'));
    }

    /** @return array<string, mixed> */
    private static function summary(Event $e): array
    {
        $host = $e->host_member_id === null ? null : Member::query()->with('user:id,name')->find($e->host_member_id);

        return ['id' => $e->id, 'title' => $e->title, 'kind' => $e->kind, 'language' => $e->language, 'startsAt' => $e->starts_at->toIso8601String(),
            'minutes' => $e->minutes, 'capacity' => $e->capacity, 'status' => $e->status, 'host' => $host === null ? 'Charm Network Global' : $host->user->name,
            'company' => $e->host_member_id === null, 'hasReplay' => $e->replay_url !== null];
    }

    private function hostOnly(Request $request, Event $event): void
    {
        abort_unless($event->host_member_id === $this->member($request)->id, 403);
    }

    private function attempt(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['event' => __($e->getMessage())]);
        }

        return back()->with('status', $message);
    }
}
