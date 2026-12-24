<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commerce\Order;
use App\Domain\Support\SupportDesk;
use App\Domain\Support\SupportTicket;
use App\Domain\Support\SupportTicketReply;
use App\Domain\Support\ZendeskClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** D14 · Support: quick answers, and tickets linked to an order, answered in Zendesk. */
final class SupportController
{
    use CurrentMember;

    public function show(Request $request, ZendeskClient $zendesk): Response
    {
        $member = $this->member($request);

        return Inertia::render('support', [
            'faqs' => config('cng-support.faqs'),
            'categories' => SupportTicket::CATEGORIES,
            'orders' => Order::query()->where('member_id', $member->id)->latest('id')->limit(10)->pluck('reference')->all(),
            'tickets' => SupportTicket::query()->with('replies')->where('user_id', $member->user_id)->latest('id')->limit(20)->get()->map(fn (SupportTicket $t): array => [
                'id' => $t->id,
                'reference' => $t->reference(),
                'subject' => $t->subject,
                'category' => SupportTicket::CATEGORIES[$t->category] ?? $t->category,
                'order' => $t->order_reference,
                'status' => $t->status,
                'at' => $t->created_at?->toIso8601String(),
                'body' => $t->body,
                // Tester round 24 Dec · the conversation with CNG support (A27).
                'replies' => $t->replies->map(fn (SupportTicketReply $r): array => ['id' => $r->id, 'staff' => $r->from_staff, 'body' => $r->body, 'at' => $r->created_at?->toIso8601String()])->all(),
            ])->all(),
            'replyByEmail' => $zendesk->isConfigured(),
        ]);
    }

    public function store(Request $request, SupportDesk $desk): RedirectResponse
    {
        $member = $this->member($request);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'subject' => ['required', 'string', 'min:4', 'max:150'],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
            'order_reference' => ['nullable', 'string', Rule::exists('orders', 'reference')->where('member_id', $member->id)],
        ], ['order_reference.exists' => 'Choose one of your own orders.']);

        $ticket = $desk->open($this->user($request), [
            'category' => (string) $data['category'],
            'subject' => (string) $data['subject'],
            'body' => (string) $data['body'],
            'order_reference' => isset($data['order_reference']) ? (string) $data['order_reference'] : null,
        ]);

        return back()->with('status', "Ticket {$ticket->reference()} sent. We reply by email to {$this->user($request)->email}.");
    }

    public function reply(Request $request, SupportTicket $ticket, SupportDesk $desk): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($ticket->user_id === $user->id, 404);
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:5000']]);
        $desk->memberReply($user, $ticket, (string) $data['body']);

        return back()->with('status', __('Added to :reference. Support will answer here and by email.', ['reference' => $ticket->reference()]));
    }
}
