<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Comms\Audience;
use App\Domain\Comms\Broadcast;
use App\Domain\Comms\Broadcasts;
use App\Domain\Comms\CommsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** D21 · Messages: team messages and CNG announcements; leaders write to their team here. */
final class MessagesController
{
    use CurrentMember;

    public function __construct(private readonly Broadcasts $broadcasts) {}

    public function index(Request $request, CommsSettings $settings): Response
    {
        $member = $this->member($request);
        $locale = app()->getLocale();
        $tab = in_array($request->query('tab'), ['write', 'notes'], true) ? (string) $request->query('tab') : 'inbox';
        $open = (int) $request->query('open', '0');
        if ($open > 0) {
            $this->broadcasts->markRead($member, $open);
        }
        $muted = DB::table('broadcast_mutes')->where('member_id', $member->id)->pluck('muted_member_id')->map(fn ($id): int => (int) $id)->all();

        $inbox = Broadcast::query()->with('sender.user:id,name')->join('broadcast_recipients', 'broadcast_recipients.broadcast_id', '=', 'broadcasts.id')
            ->where('broadcast_recipients.member_id', $member->id)->where('broadcasts.status', Broadcast::SENT)
            ->orderByDesc('broadcasts.sent_at')->limit(100)->select(['broadcasts.*', 'broadcast_recipients.read_at'])->get()
            ->map(fn (Broadcast $b): array => ['id' => $b->id, 'from' => $b->sender === null ? 'Charm Network Global' : $b->sender->user->name,
                'senderId' => $b->sender_member_id, 'company' => $b->sender_member_id === null, 'subject' => Broadcast::pick($b->subject, $locale),
                'body' => Broadcast::pick($b->body, $locale), 'sentAt' => $b->sent_at?->toIso8601String(), 'read' => $b->getAttribute('read_at') !== null || $b->id === $open])->all();

        $cannot = $this->broadcasts->cannot($member);
        $counts = [];
        if ($cannot === null) {
            foreach (['directs', 'team'] as $scope) {
                foreach (Audience::SEGMENTS as $segment) {
                    $counts[$scope][$segment] = Audience::query($member, $scope, $segment)->count();
                }
            }
        }

        return Inertia::render('messages', [
            'tab' => $tab,
            'open' => $open,
            'inbox' => $inbox,
            // Tester round 24 Dec · notes and congratulations from the upline, kept here as well as in alerts.
            'notes' => DB::table('team_notes')->join('members', 'members.id', '=', 'team_notes.sender_member_id')->join('users', 'users.id', '=', 'members.user_id')
                ->where('team_notes.recipient_member_id', $member->id)->orderByDesc('team_notes.id')->limit(50)
                ->get(['team_notes.id', 'team_notes.reason', 'team_notes.text', 'team_notes.created_at', 'users.name'])
                ->map(fn (object $n): array => ['id' => (int) $n->id, 'from' => (string) $n->name, 'congrats' => $n->reason === 'congrats',
                    'text' => (string) $n->text, 'at' => CarbonImmutable::parse((string) $n->created_at)->toIso8601String()])->all(),
            'muted' => $muted,
            'cannot' => $cannot === null ? null : __($cannot),
            'counts' => $counts,
            'weeklyLimit' => $settings->get()['weekly_limit'],
            'sentThisWeek' => Broadcast::query()->where('sender_member_id', $member->id)->where('created_at', '>=', now()->subDays(7))->whereNotIn('status', [Broadcast::REJECTED, Broadcast::REMOVED])->count(),
            'history' => Broadcast::query()->where('sender_member_id', $member->id)->latest('id')->limit(20)->get()->map(fn (Broadcast $b): array => [
                'id' => $b->id, 'subject' => Broadcast::pick($b->subject, $locale), 'status' => $b->status, 'scope' => $b->scope, 'segment' => $b->segment,
                'recipients' => $b->recipients, 'read' => DB::table('broadcast_recipients')->where('broadcast_id', $b->id)->whereNotNull('read_at')->count(),
                'note' => $b->review_note, 'at' => CarbonImmutable::parse($b->created_at)->toIso8601String()])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['scope' => ['required', Rule::in(['directs', 'team'])], 'segment' => ['required', Rule::in(Audience::SEGMENTS)],
            'subject' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'min:5', 'max:2000']]);
        $locale = app()->getLocale() === 'es' ? 'es' : 'en';

        try {
            $b = $this->broadcasts->compose($this->member($request), null, ['scope' => (string) $data['scope'], 'segment' => (string) $data['segment'],
                'subject' => [$locale => (string) $data['subject']], 'body' => [$locale => (string) $data['body']]]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['body' => __($e->getMessage())]);
        }

        return redirect()->route('member.messages', ['tab' => 'write'])->with('status', $b->status === Broadcast::PENDING
            ? __('Some wording needs a quick check by CNG before it is sent. You will see the result below.')
            : __('Sent to :count people.', ['count' => Audience::query($this->member($request), $b->scope, $b->segment)->count()]));
    }

    public function mute(Request $request, int $leader): RedirectResponse
    {
        $data = $request->validate(['mute' => ['required', 'boolean']]);
        $this->broadcasts->mute($this->member($request), $leader, (bool) $data['mute']);

        return back()->with('status', $data['mute'] ? __('Muted. You will not get team messages from this person.') : __('Unmuted.'));
    }
}
