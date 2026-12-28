<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commerce\FeeSchedule;
use App\Domain\Members\Member;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D12 · Annual fee: plan, what has been paid, how installments are collected, renewal date.
 */
final class AnnualFeeController
{
    use CurrentMember;

    public function __invoke(Request $request): Response
    {
        $member = $this->member($request);
        $rows = FeeSchedule::query()->where('member_id', $member->id)->orderBy('due_on')->orderBy('sequence')->get();

        return Inertia::render('annual-fee', [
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
