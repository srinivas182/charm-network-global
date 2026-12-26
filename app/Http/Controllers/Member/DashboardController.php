<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Domain\Dashboard\MemberDashboardTrends;
use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Growth\OnboardingChecklist;
use App\Domain\Payouts\NextPayout;
use App\Domain\Recognition\Recognition;
use App\Domain\Team\TeamActions;
use App\Http\Presenters\CommissionEntryPresenter;
use App\Http\Presenters\MemberStatusPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D3 · Dashboard (active) and D4 · Dashboard (dormant). The wallet and payment clock come first
 * (Sprint 25e): withdrawable money, the next payout day and the next release from the hold.
 */
final class DashboardController
{
    use CurrentMember;

    public function __invoke(Request $request, MemberStatusPresenter $status, GenealogyRepository $genealogy, Wallet $wallet, OnboardingChecklist $checklist, TeamActions $actions): Response
    {
        $member = $this->member($request);
        $balances = $wallet->balances($member);

        return Inertia::render('dashboard', [
            'me' => $status->present($member),
            'checklist' => $checklist->for($member),
            'followUps' => $actions->count($member),
            'celebrations' => array_slice(app(Recognition::class)->teamFeed($member, app()->getLocale(), 30, 5), 0, 5),
            'team' => $genealogy->levelStatusCounts($member->id, 5),
            // Sprint 27 · six-month earnings and team growth for the charts.
            'trends' => app(MemberDashboardTrends::class)->for($member),
            'money' => [
                'availableCents' => $balances['available']->cents,
                'heldCents' => $balances['held']->cents,
                'nextRelease' => $balances['nextRelease'] === null ? null : ['at' => $balances['nextRelease']['at']->toIso8601String(), 'cents' => $balances['nextRelease']['amount']->cents],
                'nextPayout' => app(NextPayout::class)->for($member),
                'deflation' => $wallet->deflationMeter($member),
                'recent' => CommissionEntry::query()->with('buyer.user:id,name')->where('member_id', $member->id)->whereIn('kind', ['books', 'clothing', 'reversal'])
                    ->latest('id')->limit(5)->get()->map(fn (CommissionEntry $e): array => CommissionEntryPresenter::present($e))->all(),
            ],
        ]);
    }
}
