<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Domain\Commissions\CommissionEntry;
use Carbon\CarbonImmutable;

/**
 * One ledger line for D9 and A6, including everything "Why this amount?" needs.
 */
final class CommissionEntryPresenter
{
    /** @return array<string, mixed> */
    public static function present(CommissionEntry $e, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return [
            'id' => $e->id,
            'memberId' => $e->member_id,
            'memberName' => $e->relationLoaded('member') ? $e->member->user->name : null,
            'kind' => $e->kind,
            'source' => $e->source_type,
            'sourceRef' => $e->source_ref,
            'buyer' => $e->buyer === null ? null : ['id' => $e->buyer->id, 'name' => $e->buyer->user->name],
            'level' => $e->level,
            'depth' => $e->depth,
            'bucket' => $e->bucket,
            'rule' => $e->rule_detail,
            'ruleCode' => $e->rule_code,
            'grossCents' => $e->gross_cents,
            'netCents' => $e->net_cents,
            'planVersion' => $e->plan_version,
            'earnedAt' => $e->earned_at->toIso8601String(),
            'releaseAt' => $e->release_at->toIso8601String(),
            'held' => $e->release_at->isAfter($now),
            'reverses' => $e->reverses_id,
        ];
    }
}
