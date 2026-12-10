<?php

declare(strict_types=1);

namespace App\Domain\Commissions;

use App\Domain\Members\Member;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A member's monthly commission statement, built from the append-only ledger: every line
 * earned, reversed, charged or paid out in one calendar month (New York time), with opening and
 * closing balances and year-to-date totals. For the member's records; the 1099-NEC is separate.
 */
final class CommissionStatement
{
    public const KIND_LABELS = [
        CommissionEntry::BOOKS => 'Books commission',
        CommissionEntry::CLOTHING => 'Clothing commission',
        CommissionEntry::REVERSAL => 'Reversal (refund or chargeback)',
        CommissionEntry::FEE => 'Fee',
        CommissionEntry::CHARGEBACK_FEE => 'Chargeback fee',
        CommissionEntry::PAYOUT => 'Payout',
        CommissionEntry::PAYOUT_RETURN => 'Payout returned',
    ];

    private const EARNINGS = [CommissionEntry::BOOKS, CommissionEntry::CLOTHING, CommissionEntry::REVERSAL];

    public function __construct(private readonly PlatformClock $clock) {}

    /**
     * Months (Y-m) that have ledger activity, newest first, up to 24.
     *
     * @return list<string>
     */
    public function months(Member $member): array
    {
        $first = CommissionEntry::query()->where('member_id', $member->id)->min('earned_at');

        if ($first === null) {
            return [];
        }

        $start = $this->clock->local(CarbonImmutable::parse((string) $first))->startOfMonth();
        $month = $this->clock->today()->startOfMonth();
        $out = [];

        while ($month->greaterThanOrEqualTo($start) && count($out) < 24) {
            $out[] = $month->format('Y-m');
            $month = $month->subMonth();
        }

        return $out;
    }

    /**
     * Everything the PDF shows: period, opening/closing and released/held balances, a summary by type,
     * year-to-date totals and every ledger line of the month.
     *
     * @return array<string, mixed>
     */
    public function build(Member $member, string $month): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            throw new InvalidArgumentException('Month must look like 2026-12.');
        }

        $zone = $this->clock->timezone();
        $from = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', $zone) ?: throw new InvalidArgumentException('Bad month.');
        $to = $from->addMonth();
        $fromUtc = $from->utc();
        $toUtc = $to->utc();
        $base = fn () => CommissionEntry::query()->where('member_id', $member->id);

        $entries = $base()->with('buyer.user:id,name')->where('earned_at', '>=', $fromUtc)->where('earned_at', '<', $toUtc)
            ->orderBy('earned_at')->orderBy('id')->get();

        $summary = [];
        foreach ($entries as $e) {
            $s = $summary[$e->kind] ?? ['label' => self::KIND_LABELS[$e->kind] ?? ucfirst($e->kind), 'count' => 0, 'gross' => 0, 'net' => 0];
            $s['count']++;
            $s['gross'] += $e->gross_cents;
            $s['net'] += $e->net_cents;
            $summary[$e->kind] = $s;
        }

        $earned = $entries->whereIn('kind', self::EARNINGS);
        $paid = $entries->whereIn('kind', [CommissionEntry::PAYOUT, CommissionEntry::PAYOUT_RETURN]);
        $opening = (int) $base()->where('earned_at', '<', $fromUtc)->sum('net_cents');
        $closing = $opening + (int) $entries->sum('net_cents');
        // Released by the end of the month, or by now for the month still running.
        $cutoff = $toUtc->min(CarbonImmutable::now());
        $released = (int) $base()->where('earned_at', '<', $toUtc)->where('release_at', '<=', $cutoff)->sum('net_cents');
        $yearStart = $from->startOfYear()->utc();

        return [
            'member' => ['id' => $member->id, 'name' => $member->user->name],
            'month' => $month,
            'label' => $from->format('F Y'),
            'from' => $from,
            'to' => $to->subDay(),
            'issued' => $this->clock->now(),
            'opening' => Money::cents($opening),
            'closing' => Money::cents($closing),
            'releasedAtClose' => Money::cents($released),
            'heldAtClose' => Money::cents($closing - $released),
            'summary' => array_map(fn (array $s): array => [...$s, 'gross' => Money::cents($s['gross']), 'net' => Money::cents($s['net'])], $summary),
            'earnedGross' => Money::cents((int) $earned->sum('gross_cents')),
            'earnedNet' => Money::cents((int) $earned->sum('net_cents')),
            'deflation' => Money::cents((int) $earned->sum('gross_cents') - (int) $earned->sum('net_cents')),
            'paidOut' => Money::cents(-(int) $paid->sum('net_cents')),
            'ytd' => [
                'earnedNet' => Money::cents((int) $base()->whereIn('kind', self::EARNINGS)->where('earned_at', '>=', $yearStart)->where('earned_at', '<', $toUtc)->sum('net_cents')),
                'paidOut' => Money::cents(-(int) $base()->whereIn('kind', [CommissionEntry::PAYOUT, CommissionEntry::PAYOUT_RETURN])->where('earned_at', '>=', $yearStart)->where('earned_at', '<', $toUtc)->sum('net_cents')),
            ],
            'lines' => $entries->map(fn (CommissionEntry $e): array => [
                'date' => $this->clock->local($e->earned_at)->format('M j'),
                'kind' => self::KIND_LABELS[$e->kind] ?? ucfirst($e->kind),
                'detail' => $e->rule_detail,
                'from' => $e->buyer === null ? null : $e->buyer->user->name.' (#'.$e->buyer->id.')',
                'level' => $e->level,
                'gross' => Money::cents($e->gross_cents),
                'net' => Money::cents($e->net_cents),
                'release' => $this->clock->local($e->release_at)->format('M j, Y'),
            ])->values()->all(),
        ];
    }
}
