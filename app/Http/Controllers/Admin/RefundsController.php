<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Commerce\BuybackReport;
use App\Domain\Commerce\Chargeback;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Refunds;
use App\Domain\Commissions\CommissionEntry;
use App\Http\Auth\StepUpCode;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * A8 · Refunds and clawbacks: find an order, refund it (one action reverses money, tax,
 * commissions and printing), record chargebacks, and watch negative balances.
 */
final class RefundsController
{
    public function index(Request $request): Response
    {
        $ref = strtoupper(trim((string) $request->query('ref', '')));
        $order = $ref === '' ? null : Order::query()->with(['member.user:id,name', 'items', 'fulfilment'])->where('reference', $ref)->first();
        $now = now();

        $negative = DB::table('commission_entries')->select('member_id', DB::raw('SUM(net_cents) as balance'))
            ->where('release_at', '<=', $now)->groupBy('member_id')->havingRaw('SUM(net_cents) < 0')->orderBy('balance')->limit(50)->get();
        $names = DB::table('members')->join('users', 'users.id', '=', 'members.user_id')->whereIn('members.id', $negative->pluck('member_id'))->pluck('users.name', 'members.id');

        return Inertia::render('admin/refunds', [
            'search' => $ref,
            'buyback' => app(BuybackReport::class)->build(),
            'order' => $order === null ? null : [
                'id' => $order->id,
                'reference' => $order->reference,
                'status' => $order->status,
                'source' => $order->source,
                'gateway' => $order->gateway,
                'paidAt' => $order->paid_at?->toIso8601String(),
                'totalCents' => $order->total_cents,
                'member' => $order->member === null ? null : ['id' => $order->member->id, 'name' => $order->member->user->name],
                'lines' => $order->items->map(fn ($i): array => ['description' => $i->description, 'cents' => $i->amount_cents])->all(),
                'taxCents' => $order->tax_cents,
                'print' => $order->fulfilment?->status,
                'commissionsCents' => (int) CommissionEntry::query()->where(['source_type' => 'books_order', 'source_id' => $order->id])->sum('net_cents'),
                'cancellable' => $order->source === Order::SOURCE_JOIN && $order->paid_at !== null && $order->paid_at->diffInWeekdays(now()) <= 3,
            ],
            'chargebacks' => Chargeback::query()->with(['order:id,reference', 'member.user:id,name'])->latest('id')->limit(20)->get()->map(fn (Chargeback $c): array => [
                'id' => $c->id,
                'reference' => $c->order->reference,
                'member' => $c->member === null ? null : ['id' => $c->member->id, 'name' => $c->member->user->name],
                'gateway' => $c->gateway,
                'amountCents' => $c->amount_cents,
                'feeCents' => $c->fee_cents,
                'reason' => $c->reason,
                'at' => $c->created_at?->toIso8601String(),
            ])->all(),
            'negativeBalances' => $negative->map(fn ($r): array => ['memberId' => (int) $r->member_id, 'name' => $names[$r->member_id] ?? '—', 'cents' => (int) $r->balance])->all(),
            'recentReversals' => CommissionEntry::query()->where('kind', CommissionEntry::REVERSAL)->latest('id')->limit(15)->get(['id', 'member_id', 'source_ref', 'rule_detail', 'net_cents', 'created_at'])
                ->map(fn (CommissionEntry $e): array => ['id' => $e->id, 'memberId' => $e->member_id, 'ref' => $e->source_ref, 'detail' => $e->rule_detail, 'cents' => $e->net_cents, 'at' => $e->created_at?->toIso8601String()])->all(),
        ]);
    }

    public function refund(Request $request, Order $order, Refunds $refunds, StepUpCode $stepUp): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'cancel_membership' => ['boolean'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->user($request);
        $stepUp->verify($user, $data['code']);

        try {
            $result = $refunds->refund($order, (string) $data['reason'], $user, cancelMembership: (bool) ($data['cancel_membership'] ?? false));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        if (! $result->approved()) {
            throw ValidationException::withMessages(['reason' => 'The gateway refused the refund: '.$result->message]);
        }

        return back()->with('status', "Order {$order->reference} refunded. Commissions, tax, and printing are being reversed.");
    }

    public function chargeback(Request $request, Order $order, Refunds $refunds): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'provider_ref' => ['nullable', 'string', 'max:80'],
        ]);

        if (! in_array($order->status, [Order::STATUS_PAID, Order::STATUS_REFUNDED], true)) {
            throw ValidationException::withMessages(['reason' => 'This order is '.$order->status.'.']);
        }

        $refunds->chargeback($order, (string) ($order->gateway ?? 'manual'), $data['provider_ref'] ?? null, (string) $data['reason'], $this->user($request));

        return back()->with('status', "Chargeback recorded on {$order->reference}: commissions reversed and the chargeback fee charged.");
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
