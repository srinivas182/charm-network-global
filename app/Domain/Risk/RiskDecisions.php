<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use InvalidArgumentException;

/** A person's decision on a risk case. Every decision needs a reason and is audited. */
final class RiskDecisions
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Genuine (e.g. a family sharing a card or address): payouts resume. */
    public function clear(RiskCase $case, string $reason, User $actor): void
    {
        $this->decide($case, RiskCase::CLEARED, false, $reason, $actor, 'risk.case_cleared');
    }

    /** Abuse confirmed: payouts stay held until a person releases them. */
    public function confirm(RiskCase $case, string $reason, User $actor): void
    {
        $this->decide($case, RiskCase::CONFIRMED, true, $reason, $actor, 'risk.case_confirmed');
    }

    /** Hold or release payouts while the case is still being looked at. */
    public function setHold(RiskCase $case, bool $hold, string $reason, User $actor): void
    {
        if ($case->status === RiskCase::CLEARED) {
            throw new InvalidArgumentException('This case is cleared. Reopen it by confirming instead.');
        }

        $this->decide($case, $case->status, $hold, $reason, $actor, $hold ? 'risk.payouts_held' : 'risk.payouts_released');
    }

    private function decide(RiskCase $case, string $status, bool $hold, string $reason, User $actor, string $action): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidArgumentException('Please give a reason (at least 5 characters).');
        }

        $before = ['status' => $case->status, 'hold' => $case->hold];
        $case->forceFill(['status' => $status, 'hold' => $hold, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => mb_substr($reason, 0, 500)])->save();
        $this->audit->record($action, $case, $reason, ['before' => $before, 'members' => $case->members()->pluck('members.id')->all()], $actor);
    }
}
