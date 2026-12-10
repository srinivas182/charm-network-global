<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\CommissionStatement;
use App\Domain\Commissions\Wallet;
use App\Http\Presenters\CommissionEntryPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D9 · Commission history: every line with the rule that decided it, deflation, the plan
 * version and the release date. Includes levels the member missed (dormant or unqualified),
 * so they see what staying qualified is worth.
 */
final class CommissionsController
{
    use CurrentMember;

    public const FILTERS = ['all', 'books', 'clothing', 'skipped', 'reversal', 'fee'];

    public function __invoke(Request $request, Wallet $wallet): Response
    {
        $member = $this->member($request);
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? (string) $request->query('filter') : 'all';
        $cycleOnly = $request->boolean('cycle');
        $cycle = $member->openCycle();
        $now = CarbonImmutable::now();

        $entries = CommissionEntry::query()->with('buyer.user:id,name')->where('member_id', $member->id)
            ->when($filter !== 'all', fn ($q) => $q->where('kind', $filter))
            ->when($cycleOnly && $cycle !== null, fn ($q) => $q->where('member_cycle_id', $cycle?->id))
            ->latest('id')->paginate(25)->withQueryString()
            ->through(fn (CommissionEntry $e): array => CommissionEntryPresenter::present($e, $now));

        $totals = CommissionEntry::query()->where('member_id', $member->id)
            ->when($cycle !== null, fn ($q) => $q->where('member_cycle_id', $cycle?->id), fn ($q) => $q->whereRaw('1 = 0'))
            ->selectRaw("COALESCE(SUM(CASE WHEN bucket = 'L1' THEN net_cents ELSE 0 END), 0) as l1, COALESCE(SUM(CASE WHEN bucket = 'L2_5' THEN gross_cents ELSE 0 END), 0) as l25_gross, COALESCE(SUM(CASE WHEN bucket = 'L2_5' THEN net_cents ELSE 0 END), 0) as l25_net")
            ->first();

        return Inertia::render('commissions', [
            'entries' => $entries,
            'statementMonths' => app(CommissionStatement::class)->months($member),
            'filter' => $filter,
            'cycleOnly' => $cycleOnly,
            'cycle' => $cycle === null ? null : ['number' => $cycle->number, 'startsOn' => $cycle->starts_on->toDateString(), 'resetsOn' => $cycle->ends_on->toDateString()],
            'totals' => [
                'level1Cents' => (int) ($totals->l1 ?? 0),
                'level25GrossCents' => (int) ($totals->l25_gross ?? 0),
                'level25NetCents' => (int) ($totals->l25_net ?? 0),
            ],
            'missed' => CommissionEntry::query()->where(['member_id' => $member->id, 'kind' => CommissionEntry::SKIPPED])->count(),
            'deflation' => $wallet->deflationMeter($member),
        ]);
    }
}
