<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Http\Presenters\CommissionEntryPresenter;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D8 · Wallet & payouts: available, in hold with each release date, deflation meter.
 * Withdrawals to Paymenture arrive in Week 4.
 */
final class WalletController
{
    use CurrentMember;

    public function __invoke(Request $request, Wallet $wallet, PlatformClock $clock): Response
    {
        $member = $this->member($request);
        $now = CarbonImmutable::now();
        $balances = $wallet->balances($member, $now);

        // Upcoming releases by business day in the platform time zone.
        $releases = CommissionEntry::query()->where('member_id', $member->id)->where('release_at', '>', $now)
            ->orderBy('release_at')->get(['release_at', 'net_cents'])
            ->groupBy(fn (CommissionEntry $e): string => $clock->local($e->release_at)->toDateString())
            ->map(fn ($rows, string $day): array => ['day' => $day, 'cents' => (int) $rows->sum('net_cents')])
            ->values()->take(14)->all();

        return Inertia::render('wallet', [
            'available' => $balances['available']->cents,
            'held' => $balances['held']->cents,
            'earned' => $balances['earned']->cents,
            'nextRelease' => $balances['nextRelease'] === null ? null : ['at' => $balances['nextRelease']['at']->toIso8601String(), 'cents' => $balances['nextRelease']['amount']->cents],
            'releases' => $releases,
            'deflation' => $wallet->deflationMeter($member),
            'recent' => CommissionEntry::query()->with('buyer.user:id,name')->where('member_id', $member->id)->where('net_cents', '!=', 0)
                ->latest('id')->limit(10)->get()->map(fn (CommissionEntry $e): array => CommissionEntryPresenter::present($e, $now))->all(),
        ]);
    }
}
