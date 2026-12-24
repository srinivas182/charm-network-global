<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Support\SupportDesk;
use App\Domain\Support\SupportTicket;
use App\Domain\Support\SupportTicketReply;
use App\Domain\Support\ZendeskClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * A27 · Support tickets (tester round 24 Dec): every D14 ticket a member opens, with the
 * conversation, a reply box and the status. Works with or without Zendesk.
 */
final class SupportTicketsController
{
    public const FILTERS = ['waiting', 'pending', 'solved', 'all'];

    public function index(Request $request, ZendeskClient $zendesk): Response
    {
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? (string) $request->query('filter') : 'waiting';
        $search = trim((string) $request->query('q', ''));
        $open = (int) $request->query('open', '0');

        $tickets = SupportTicket::query()->with('user:id,name,email')
            ->when($filter === 'waiting', fn ($q) => $q->where('waiting_on_staff', true)->whereIn('status', SupportTicket::OPEN))
            ->when($filter === 'pending', fn ($q) => $q->where('waiting_on_staff', false)->whereIn('status', SupportTicket::OPEN))
            ->when($filter === 'solved', fn ($q) => $q->whereNotIn('status', SupportTicket::OPEN))
            ->when($search !== '', function ($q) use ($search): void {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $id = preg_match('/^(?:CNG-T)?0*(\d+)$/i', $search, $m) === 1 ? (int) $m[1] : null;
                $q->where(fn ($w) => $w->where('subject', 'like', $term)->orWhere('order_reference', 'like', $term)
                    ->orWhere('member_id', ctype_digit($search) ? (int) $search : -1)
                    ->when($id !== null, fn ($x) => $x->orWhere('id', $id))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term)));
            })
            ->orderByDesc('waiting_on_staff')->orderByRaw('COALESCE(last_reply_at, created_at) DESC')->limit(100)->get();

        $current = $open > 0 ? SupportTicket::query()->with(['user:id,name,email', 'replies.user:id,name'])->find($open) : null;

        return Inertia::render('admin/support', [
            'filter' => $filter,
            'search' => $search,
            'counts' => [
                'waiting' => SupportTicket::query()->where('waiting_on_staff', true)->whereIn('status', SupportTicket::OPEN)->count(),
                'pending' => SupportTicket::query()->where('waiting_on_staff', false)->whereIn('status', SupportTicket::OPEN)->count(),
            ],
            'tickets' => $tickets->map(fn (SupportTicket $t): array => $this->row($t))->all(),
            'current' => $current === null ? null : $this->row($current) + [
                'body' => $current->body,
                'zendeskId' => $current->zendesk_id,
                'replies' => $current->replies->map(fn (SupportTicketReply $r): array => [
                    'id' => $r->id, 'staff' => $r->from_staff, 'author' => $r->user->name, 'body' => $r->body, 'at' => $r->created_at?->toIso8601String(),
                ])->all(),
            ],
            'statuses' => SupportTicket::STAFF_STATUSES,
            'zendesk' => $zendesk->isConfigured(),
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket, SupportDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'status' => ['required', Rule::in(SupportTicket::STAFF_STATUSES)],
        ]);

        try {
            $desk->reply($request->user() ?? abort(401), $ticket->loadMissing('user'), (string) $data['body'], (string) $data['status']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['body' => __($e->getMessage())]);
        }

        return redirect()->route('admin.support', ['open' => $ticket->id, 'filter' => 'all'])
            ->with('status', __('Reply sent to :name. They get an email and an alert.', ['name' => $ticket->user->name]));
    }

    public function status(Request $request, SupportTicket $ticket, SupportDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(SupportTicket::STAFF_STATUSES)],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $desk->setStatus($request->user() ?? abort(401), $ticket, (string) $data['status'], (string) $data['reason']);

        return back()->with('status', __('Ticket :reference updated.', ['reference' => $ticket->reference()]));
    }

    /** @return array<string, mixed> */
    private function row(SupportTicket $t): array
    {
        return [
            'id' => $t->id,
            'reference' => $t->reference(),
            'subject' => $t->subject,
            'category' => __(SupportTicket::CATEGORIES[$t->category] ?? $t->category),
            'order' => $t->order_reference,
            'status' => $t->status,
            'waiting' => $t->waiting_on_staff && in_array($t->status, SupportTicket::OPEN, true),
            'member' => ['name' => $t->user->name, 'email' => $t->user->email, 'id' => $t->member_id],
            'at' => $t->created_at?->toIso8601String(),
            'lastReplyAt' => $t->last_reply_at?->toIso8601String(),
        ];
    }
}
