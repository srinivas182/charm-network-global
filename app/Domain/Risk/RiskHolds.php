<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use Illuminate\Support\Facades\DB;

/** Which members have payouts held by a risk case (open or confirmed, with hold on). */
final class RiskHolds
{
    /**
     * @param  list<int>  $memberIds
     * @return array<int, list<int>> member id => case ids holding their payouts
     */
    public function for(array $memberIds): array
    {
        $out = [];

        foreach (array_chunk($memberIds, 1000) as $chunk) {
            foreach (DB::table('risk_case_members')->join('risk_cases', 'risk_cases.id', '=', 'risk_case_members.risk_case_id')
                ->whereIn('risk_case_members.member_id', $chunk)->where('risk_cases.hold', true)
                ->whereIn('risk_cases.status', [RiskCase::OPEN, RiskCase::CONFIRMED])
                ->get(['risk_case_members.member_id', 'risk_cases.id']) as $row) {
                $out[(int) $row->member_id][] = (int) $row->id;
            }
        }

        return $out;
    }
}
