<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Compliance\Compliance;
use App\Domain\Compliance\RetailSale;
use App\Jobs\EvaluateBadges;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D10 · Retail sales log: record retail sales, see the retail share against the 70% target,
 * and sign the monthly attestation.
 */
final class RetailLogController
{
    use CurrentMember;

    public const STATEMENT = 'I confirm that at least 70% of the products I bought this month were sold to retail customers or used personally, and that I am not stockpiling inventory to qualify for commissions.';

    public function show(Request $request, Compliance $compliance, PlatformClock $clock): Response
    {
        $member = $this->member($request);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) === 1 ? (string) $request->query('month') : $clock->today()->format('Y-m');

        return Inertia::render('retail-log', [
            'month' => $month,
            'meter' => $compliance->retailMeter($member, $month),
            'sales' => RetailSale::query()->where('member_id', $member->id)->where('sold_on', 'like', $month.'%')->orderByDesc('sold_on')->get()
                ->map(fn (RetailSale $s): array => ['id' => $s->id, 'soldOn' => $s->sold_on->toDateString(), 'customer' => $s->customer_name, 'items' => $s->items, 'cents' => $s->amount_cents, 'method' => $s->payment_method, 'confirmation' => $s->confirmation])->all(),
            'attestedAt' => DB::table('compliance_attestations')->where(['member_id' => $member->id, 'month' => $month])->value('attested_at'),
            'statement' => self::STATEMENT,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sold_on' => ['required', 'date', 'before_or_equal:today', 'after:-13 months'],
            'customer_name' => ['required', 'string', 'max:120'],
            'items' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'payment_method' => ['required', 'string', 'max:30'],
            'confirmation' => ['nullable', 'string', 'max:120'],
        ], ['amount.regex' => 'Enter the amount in dollars, e.g. 49.99.']);

        RetailSale::create([
            'member_id' => $this->member($request)->id,
            'sold_on' => $data['sold_on'],
            'customer_name' => $data['customer_name'],
            'items' => $data['items'],
            'amount_cents' => Money::of((string) $data['amount'])->cents,
            'payment_method' => $data['payment_method'],
            'confirmation' => $data['confirmation'] ?? null,
        ]);
        EvaluateBadges::dispatch($this->member($request)->id)->afterCommit();

        return back()->with('status', 'Sale recorded.');
    }

    public function destroy(Request $request, RetailSale $sale): RedirectResponse
    {
        abort_unless($sale->member_id === $this->member($request)->id, 404);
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
