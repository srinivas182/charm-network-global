<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Compliance\Compliance;
use App\Domain\Compliance\HonestyReceipts;
use App\Domain\Compliance\RetailSale;
use App\Jobs\EvaluateBadges;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * D10 · Retail sales log: record Honesty Receipts (Sprint 25c), see the retail share against the
 * 70% target, and sign the monthly attestation.
 */
final class RetailLogController
{
    use CurrentMember;

    public const STATEMENT = 'I confirm that at least 70% of the products I bought this month were sold to retail customers or used personally, and that I am not stockpiling inventory to qualify for commissions.';

    public function show(Request $request, Compliance $compliance, PlatformClock $clock, HonestyReceipts $receipts): Response
    {
        $member = $this->member($request);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) === 1 ? (string) $request->query('month') : $clock->today()->format('Y-m');

        return Inertia::render('retail-log', [
            'month' => $month,
            'meter' => $compliance->retailMeter($member, $month),
            'sales' => RetailSale::query()->where('member_id', $member->id)->where('sold_on', 'like', $month.'%')->orderByDesc('sold_on')->get()
                ->map(fn (RetailSale $s): array => ['id' => $s->id, 'soldOn' => $s->sold_on->toDateString(), 'customer' => $s->customer_name, 'email' => $s->customer_email,
                    'items' => $s->items, 'cents' => $s->amount_cents, 'method' => $s->payment_method, 'confirmation' => $s->confirmation, 'receipt' => $s->receipt_status,
                    'removable' => $s->receipt_status === null || $s->receipt_status === RetailSale::AWAITING])->all(),
            'receipts' => $receipts->month($member->id, $month),
            'certification' => HonestyReceipts::CERTIFICATION,
            'daysLeftInMonth' => (int) $clock->today()->diffInDays($clock->today()->endOfMonth()->startOfDay()) + 1,
            'attestedAt' => DB::table('compliance_attestations')->where(['member_id' => $member->id, 'month' => $month])->value('attested_at'),
            'statement' => self::STATEMENT,
        ]);
    }

    /** Sprint 25c · Honesty Receipt: the client's form, certification required; the customer gets a receipt to confirm. */
    public function store(Request $request, HonestyReceipts $receipts): RedirectResponse
    {
        $data = $request->validate([
            'sold_on' => ['required', 'date', 'before_or_equal:today', 'after:-13 months'],
            'customer_name' => ['required', 'string', 'min:3', 'max:120', 'regex:/\S+\s+\S+/'],
            'customer_email' => ['required', 'email:rfc', 'max:190'],
            'product' => ['required', Rule::in(RetailSale::PRODUCTS)],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'amount' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'payment_method' => ['required', Rule::in(RetailSale::PAYMENT_METHODS)],
            'certify' => ['accepted'],
        ], [
            'amount.regex' => __('Enter the amount in dollars, e.g. 49.99.'),
            'customer_name.regex' => __('Enter the customer\'s first and last name.'),
            'certify.accepted' => __('Tick the certification to record the sale.'),
        ]);
        $member = $this->member($request);

        try {
            $receipts->record($member, [
                'sold_on' => (string) $data['sold_on'], 'customer_name' => (string) $data['customer_name'], 'customer_email' => (string) $data['customer_email'],
                'product' => (string) $data['product'], 'quantity' => (int) $data['quantity'], 'amount' => (string) $data['amount'], 'payment_method' => (string) $data['payment_method'],
            ], $request->ip());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['customer_email' => $e->getMessage()]);
        }
        EvaluateBadges::dispatch($member->id)->afterCommit();

        return back()->with('status', __('Sale recorded. We emailed :email a receipt to confirm the purchase.', ['email' => mb_strtolower((string) $data['customer_email'])]));
    }

    public function destroy(Request $request, RetailSale $sale): RedirectResponse
    {
        abort_unless($sale->member_id === $this->member($request)->id, 404);
        // A confirmed or disputed receipt is evidence: it stays.
        if (! in_array($sale->receipt_status, [null, RetailSale::AWAITING], true)) {
            return back()->with('status', __('Receipts the customer has answered cannot be removed.'));
        }
        $sale->delete();

        return back()->with('status', 'Sale removed.');
    }

    public function attest(Request $request, Compliance $compliance, PlatformClock $clock): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']]);
        $compliance->attest($this->member($request), $clock->today()->format('Y-m'), self::STATEMENT, $request->ip());

        return back()->with('status', 'Thank you. This month is signed.');
    }
}
