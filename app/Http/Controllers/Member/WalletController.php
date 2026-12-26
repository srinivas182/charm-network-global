<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Payouts\NextPayout;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutBatch;
use App\Domain\Payouts\PayoutMode;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutService;
use App\Http\Presenters\CommissionEntryPresenter;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D8 · Wallet & payouts: available, in hold with each release date, deflation meter.
 * Payouts go to the member's account at the chosen provider (Paymenture or PayQuicker).
 */
final class WalletController
{
    use CurrentMember;

    public function __invoke(Request $request, Wallet $wallet, PlatformClock $clock, PayoutService $payouts, PayoutProviders $providers): Response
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

        $mode = app(PayoutMode::class)->current();

        return Inertia::render('wallet', [
            'available' => $balances['available']->cents,
            'held' => $balances['held']->cents,
            'earned' => $balances['earned']->cents,
            'nextRelease' => $balances['nextRelease'] === null ? null : ['at' => $balances['nextRelease']['at']->toIso8601String(), 'cents' => $balances['nextRelease']['amount']->cents],
            'releases' => $releases,
            'deflation' => $wallet->deflationMeter($member),
            'paidOut' => $wallet->paidOut($member)->cents,
            'frozen' => $wallet->isFrozen($member),
            'nextPayout' => app(NextPayout::class)->for($member),
            'payout' => [
                'provider' => $providers->chosen(),
                'account' => $payouts->account($member)?->masked(),
                'blockers' => $payouts->blockers($member),
                'portalUrl' => $providers->portalUrl(),
                'walletSignIn' => $providers->chosen() === 'paymenture' && $payouts->account($member) !== null
                    && ($mode === PayoutMode::TEST || app(IntegrationVault::class)->config(Provider::Paymenture)?->get('sso_enabled') === 'yes'),
                // Sprint 28a · test (simulated Paymenture wallet), sandbox (no real money) or live.
                'mode' => $mode,
                'history' => Payout::query()->where('member_id', $member->id)
                    ->whereIn('payout_batch_id', PayoutBatch::query()->select('id')->where('status', '!=', PayoutBatch::DRAFT))->latest('id')->limit(10)->get()
                    ->map(fn (Payout $p): array => ['id' => $p->id, 'cents' => $p->amount_cents, 'status' => $p->status, 'at' => $p->created_at?->toIso8601String(), 'failure' => $p->failure])->all(),
            ],
            'recent' => CommissionEntry::query()->with('buyer.user:id,name')->where('member_id', $member->id)->where('net_cents', '!=', 0)
                ->latest('id')->limit(10)->get()->map(fn (CommissionEntry $e): array => CommissionEntryPresenter::present($e, $now))->all(),
        ]);
    }
}
