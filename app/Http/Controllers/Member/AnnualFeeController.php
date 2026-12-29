<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commerce\FeeSchedule;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D12 · Membership fees: plan, what has been paid, how installments are collected, renewal date.
 * Sprint 29e · also monthly membership (next charge, this membership year).
 */
final class AnnualFeeController
{
    use CurrentMember;

    public function __invoke(Request $request): Response
    {
        $member = $this->member($request);
        $rows = FeeSchedule::query()->where('member_id', $member->id)->orderBy('due_on')->orderBy('sequence')->get();
        $next = $rows->firstWhere('status', FeeSchedule::DUE);
        $yearStart = $member->joined_at->addYears((int) floor($member->joined_at->diffInYears(now())));

        return Inertia::render('annual-fee', [
            'nextCharge' => $next === null ? null : ['dueOn' => $next->due_on->toDateString(), 'amountCents' => $next->amount_cents],
            'paidThisYearCents' => (int) $rows->where('status', FeeSchedule::PAID)->filter(fn (FeeSchedule $f): bool => $f->paid_at !== null && $f->paid_at->greaterThanOrEqualTo($yearStart))->sum('amount_cents'),
            'yearStartedOn' => $yearStart->toDateString(),
            'monthlyOffered' => app(CompPlanRepository::class)->current()->monthlyFee()?->cents,
            'plan' => $member->annual_plan ?? Member::PLAN_INSTALMENTS,
            'paidCents' => (int) $rows->where('status', FeeSchedule::PAID)->sum('amount_cents'),
            'totalCents' => (int) $rows->sum('amount_cents'),
            'renewsOn' => $member->joined_at->addYear()->toDateString(),
            'schedule' => $rows->map(fn (FeeSchedule $f): array => [
                'kind' => $f->kind,
                'sequence' => $f->sequence,
                'dueOn' => $f->due_on->toDateString(),
                'amountCents' => $f->amount_cents,
                'status' => $f->status,
                'paidVia' => $f->paid_via,
            ])->all(),
        ]);
    }
}
