<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Members\Member;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sprint 28a · a simulated Paymenture e-wallet, used only in test mode (before CNG's Paymenture keys are
 * entered). Test payouts land here and the member can "withdraw to bank", so William's team can walk
 * through the whole flow. No money moves; nothing here is used once Paymenture is connected.
 */
final class TestPaymentureWallet
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Paid test payouts (provider reference "test-…") credited to the member. */
    public function credits(Member $member): int
    {
        return (int) Payout::query()->where('member_id', $member->id)->where('status', Payout::PAID)
            ->where('provider_ref', 'like', 'test-%')->sum('amount_cents');
    }

    public function withdrawn(Member $member): int
    {
        return (int) DB::table('test_wallet_withdrawals')->where('member_id', $member->id)->sum('amount_cents');
    }

    public function balance(Member $member): int
    {
        return $this->credits($member) - $this->withdrawn($member);
    }

    /** @return list<array{id: string, kind: string, cents: int, at: string|null, ref: string}> */
    public function history(Member $member): array
    {
        $in = Payout::query()->where('member_id', $member->id)->where('status', Payout::PAID)->where('provider_ref', 'like', 'test-%')
            ->latest('id')->limit(25)->get()
            ->map(fn (Payout $p): array => ['id' => 'p'.$p->id, 'kind' => 'payout', 'cents' => $p->amount_cents, 'at' => $p->created_at?->toIso8601String(), 'ref' => (string) $p->provider_ref]);
        $out = DB::table('test_wallet_withdrawals')->where('member_id', $member->id)->latest('id')->limit(25)->get()
            ->map(fn (object $w): array => ['id' => 'w'.$w->id, 'kind' => 'withdrawal', 'cents' => -1 * (int) $w->amount_cents,
                'at' => CarbonImmutable::parse((string) $w->created_at)->toIso8601String(), 'ref' => 'Bank ••'.$w->bank_last4]);

        return array_values($in->concat($out)->sortByDesc('at')->values()->all());
    }

    public function withdraw(Member $member, int $cents, string $bankLast4): void
    {
        if ($cents <= 0 || $cents > $this->balance($member)) {
            throw new InvalidArgumentException('Enter an amount up to your test wallet balance.');
        }

        DB::table('test_wallet_withdrawals')->insert(['member_id' => $member->id, 'amount_cents' => $cents, 'bank_last4' => $bankLast4, 'created_at' => now()]);
        $this->audit->record('payouts.test_withdrawal', $member, 'Test mode', ['cents' => $cents]);
    }
}
