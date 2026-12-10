<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Comms\Audience;
use App\Domain\Comms\Broadcast;
use App\Domain\Comms\Broadcasts;
use App\Domain\Comms\CommsSettings;
use App\Domain\Comms\Event;
use App\Domain\Comms\Events;
use App\Domain\Sites\ClaimChecker;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A22 · Communications: announcements, CNG events, and review of leader broadcasts and events. */
final class CommsController
{
    public function __construct(private readonly Broadcasts $broadcasts, private readonly Events $events) {}

    public function index(Request $request, CommsSettings $settings): Response
    {
        $tab = in_array($request->query('tab'), ['review', 'messages', 'events', 'settings'], true) ? (string) $request->query('tab') : 'review';
        $flags = fn (?array $f): array => array_map(fn (array $x): array => $x + ['label' => ClaimChecker::LABELS[$x['category']] ?? $x['category']], $f ?? []);
        $b = fn (Broadcast $x): array => ['id' => $x->id, 'from' => $x->sender === null ? 'Charm Network Global' : $x->sender->user->name, 'subject' => $x->subject,
            'body' => $x->body, 'scope' => $x->scope, 'segment' => $x->segment, 'status' => $x->status, 'flags' => $flags($x->flags), 'recipients' => $x->recipients,
            'read' => DB::table('broadcast_recipients')->where('broadcast_id', $x->id)->whereNotNull('read_at')->count(),
            'sendAt' => $x->send_at?->toIso8601String(), 'sentAt' => $x->sent_at?->toIso8601String(), 'note' => $x->review_note];
        $e = fn (Event $x): array => ['id' => $x->id, 'title' => $x->title, 'description' => $x->description, 'host' => $x->host === null ? 'Charm Network Global' : $x->host->user->name,
            'kind' => $x->kind, 'startsAt' => $x->starts_at->toIso8601String(), 'status' => $x->status, 'flags' => $flags($x->flags),
            'going' => DB::table('event_rsvps')->where('event_id', $x->id)->where('status', 'going')->count(),
            'attended' => DB::table('event_rsvps')->where('event_id', $x->id)->whereNotNull('attended_at')->count(), 'firstTime' => $x->host_member_id !== null
                && ! Event::query()->where('host_member_id', $x->host_member_id)->where('status', Event::PUBLISHED)->exists()];

        return Inertia::render('admin/comms', [
            'tab' => $tab,
            'pendingBroadcasts' => Broadcast::query()->with('sender.user:id,name')->where('status', Broadcast::PENDING)->oldest()->get()->map($b)->all(),
            'pendingEvents' => Event::query()->with('host.user:id,name')->where('status', Event::PENDING)->orderBy('starts_at')->get()->map($e)->all(),
            'messages' => $tab === 'messages' ? Broadcast::query()->with('sender.user:id,name')->whereIn('status', [Broadcast::SENT, Broadcast::SCHEDULED, Broadcast::REMOVED])->latest('id')->limit(50)->get()->map($b)->all() : [],
            'events' => $tab === 'events' ? Event::query()->with('host.user:id,name')->where('starts_at', '>=', now()->subDays(30))->orderBy('starts_at')->limit(100)->get()->map($e)->all() : [],
            'audience' => collect(Audience::SEGMENTS)->mapWithKeys(fn (string $s): array => [$s => Audience::query(null, 'all', $s)->count()])->all(),
            'settings' => $settings->get(),
        ]);
    }

    public function announce(Request $request): RedirectResponse
    {
        $data = $request->validate(['segment' => ['required', Rule::in(Audience::SEGMENTS)], 'subject' => ['required', 'array'], 'body' => ['required', 'array'], 'send_at' => ['nullable', 'date']]);
        $this->attempt(fn () => $this->broadcasts->compose(null, $this->user($request), ['scope' => 'all', 'segment' => (string) $data['segment'],
            'subject' => (array) $data['subject'], 'body' => (array) $data['body'], 'send_at' => $data['send_at'] ?? null]), 'announce');

        return redirect()->route('admin.comms', ['tab' => 'messages'])->with('status', empty($data['send_at']) ? 'Announcement sent.' : 'Announcement scheduled.');
    }

    public function decideBroadcast(Request $request, Broadcast $broadcast): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'reject', 'remove'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $u = $this->user($request);
        $this->attempt(fn () => match ($data['action']) {
            'approve' => $this->broadcasts->approve($broadcast, (string) $data['reason'], $u),
            'reject' => $this->broadcasts->reject($broadcast, (string) $data['reason'], $u),
            default => $this->broadcasts->remove($broadcast, (string) $data['reason'], $u),
        }, 'reason');

        return back()->with('status', 'Done.');
    }

    public function createEvent(Request $request): RedirectResponse
    {
        $this->attempt(fn () => $this->events->create(null, $this->user($request), (array) $request->only(['title', 'description', 'language', 'kind', 'meeting_url', 'address', 'starts_at', 'minutes', 'capacity'])), 'event');

        return redirect()->route('admin.comms', ['tab' => 'events'])->with('status', 'Event published for all members.');
    }

    public function decideEvent(Request $request, Event $event): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'reject', 'cancel'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $u = $this->user($request);
        $this->attempt(fn () => match ($data['action']) {
            'approve' => $this->events->approve($event, (string) $data['reason'], $u),
            'reject' => $this->events->reject($event, (string) $data['reason'], $u),
            default => $this->events->cancel($event, (string) $data['reason'], $u),
        }, 'reason');

        return back()->with('status', 'Done.');
    }

    public function settings(Request $request, CommsSettings $settings): RedirectResponse
    {
        $data = $request->validate(['min_directs' => ['required', 'integer', 'min:0', 'max:50'], 'weekly_limit' => ['required', 'integer', 'min:1', 'max:14'],
            'leader_in_person' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $settings->save(['min_directs' => (int) $data['min_directs'], 'weekly_limit' => (int) $data['weekly_limit'], 'leader_in_person' => (bool) $data['leader_in_person']], (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Settings saved.');
    }

    private function attempt(callable $action, string $field): void
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
