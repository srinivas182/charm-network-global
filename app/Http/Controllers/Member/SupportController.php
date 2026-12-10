<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commerce\Order;
use App\Domain\Support\SupportDesk;
use App\Domain\Support\SupportTicket;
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
            'tickets' => SupportTicket::query()->where('user_id', $member->user_id)->latest('id')->limit(20)->get()->map(fn (SupportTicket $t): array => [
                'id' => $t->id,
                'reference' => $t->reference(),
                'subject' => $t->subject,
                'category' => SupportTicket::CATEGORIES[$t->category] ?? $t->category,
                'order' => $t->order_reference,
                'status' => $t->status,
                'at' => $t->created_at?->toIso8601String(),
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
}
