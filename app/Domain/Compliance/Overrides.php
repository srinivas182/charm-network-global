<?php

declare(strict_types=1);

namespace App\Domain\Compliance;

use App\Domain\Commerce\FeeSchedule;
use App\Domain\Members\Member;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Super Admin overrides (A9). Every override needs a reason and is audited; time-bound ones
 * carry an expiry.
 *  - extend_restart: moves a dormant member's restart deadline.
 *  - keep_position: the member is never forfeited before the expiry.
 *  - waive_instalment: an annual-fee installment is waived.
 */
final class Overrides
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $details */
    public function grant(Member $member, string $type, array $details, string $reason, ?CarbonImmutable $expiresAt, User $actor): MemberOverride
    {
        return DB::transaction(function () use ($member, $type, $details, $reason, $expiresAt, $actor): MemberOverride {
            switch ($type) {
                case MemberOverride::EXTEND_RESTART:
                    if (! $member->isDormant()) {
                        throw new InvalidArgumentException('Only a dormant member has a restart deadline to extend.');
                    }
                    $until = CarbonImmutable::parse((string) ($details['until'] ?? ''));
                    if ($member->restart_deadline !== null && ! $until->isAfter($member->restart_deadline)) {
                        throw new InvalidArgumentException('Choose a date after the current deadline ('.$member->restart_deadline->toFormattedDateString().').');
                    }
                    $details = ['from' => $member->restart_deadline?->toDateString(), 'until' => $until->toDateString()];
                    $member->forceFill(['restart_deadline' => $until->toDateString()])->save();
                    $expiresAt = $until->endOfDay();
                    break;

                case MemberOverride::KEEP_POSITION:
                    if ($expiresAt === null || ! $expiresAt->isFuture()) {
                        throw new InvalidArgumentException('Keeping a position needs an expiry date in the future.');
                    }
                    break;

                case MemberOverride::WAIVE_INSTALMENT:
                    $fee = FeeSchedule::query()->where(['member_id' => $member->id, 'id' => (int) ($details['fee_id'] ?? 0)])->whereIn('status', [FeeSchedule::DUE, FeeSchedule::FAILED])->first()
                        ?? throw new InvalidArgumentException('Choose an installment that is still due.');
                    $fee->forceFill(['status' => FeeSchedule::WAIVED])->save();
                    $details = ['fee_id' => $fee->id, 'sequence' => $fee->sequence, 'amount_cents' => $fee->amount_cents];
                    $expiresAt = null;
                    break;

                default:
                    throw new InvalidArgumentException('Unknown override.');
            }

            $override = MemberOverride::create([
                'member_id' => $member->id,
                'type' => $type,
                'details' => $details,
                'reason' => $reason,
                'expires_at' => $expiresAt,
                'created_by' => $actor->id,
            ]);

            $this->audit->record('override.'.$type, $member, $reason, $details + ['expires_at' => $expiresAt?->toIso8601String()], $actor);

            return $override;
        });
    }

    public function revoke(MemberOverride $override, string $reason, User $actor): void
    {
        $override->forceFill(['revoked_at' => now()])->save();
        $this->audit->record('override.revoked', $override->member, $reason, ['override' => $override->id, 'type' => $override->type], $actor);
    }

    public static function keepsPosition(int $memberId): bool
    {
        return MemberOverride::query()->where(['member_id' => $memberId, 'type' => MemberOverride::KEEP_POSITION])
            ->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
    }
}
