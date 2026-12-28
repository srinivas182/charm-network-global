<?php

declare(strict_types=1);

namespace App\Domain\Commissions;

use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of the append-only commission ledger (rule 3). Rows are only ever inserted;
 * a correction is a new reversing row that points at the row it reverses.
 *
 * @property int $id
 * @property int $member_id
 * @property string $kind
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string|null $source_ref
 * @property int|null $buyer_member_id
 * @property int|null $level
 * @property int|null $depth
 * @property string|null $bucket
 * @property string $rule_code
 * @property string $rule_detail
 * @property int $gross_cents
 * @property int $net_cents
 * @property int|null $member_cycle_id
 * @property int|null $buyer_cycle_id
 * @property string $plan_version
 * @property CarbonImmutable $earned_at
 * @property CarbonImmutable $release_at
 * @property int|null $reverses_id
 * @property array<string, mixed>|null $facts what the engine knew when it decided the line (for plan replays)
 * @property CarbonImmutable|null $created_at
 * @property-read Member $member
 * @property-read Member|null $buyer
 */
final class CommissionEntry extends Model
{
    public const BOOKS = 'books';

    public const CLOTHING = 'clothing';

    /** A level that was not paid (dormant, unqualified, forfeited): $0.00, kept to explain the walk. */
    public const SKIPPED = 'skipped';

    public const REVERSAL = 'reversal';

    /** Annual fee installment taken from available commissions. */
    public const FEE = 'fee';

    /** $50.00 chargeback fee charged to the buyer. */
    public const CHARGEBACK_FEE = 'chargeback_fee';

    /** Money sent to the member's payout account (Paymenture / PayQuicker). */
    public const PAYOUT = 'payout';

    /** A payout that failed or came back: the money returns to the wallet. */
    public const PAYOUT_RETURN = 'payout_return';

    public const BUCKET_L1 = 'L1';

    public const BUCKET_L2_5 = 'L2_5';

    public const UPDATED_AT = null;

    protected $table = 'commission_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'earned_at' => 'immutable_datetime',
            'release_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'gross_cents' => 'integer',
            'net_cents' => 'integer',
            'level' => 'integer',
            'depth' => 'integer',
            'facts' => 'array',
        ];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('The commission ledger is append-only: add a reversing entry instead.'));
        self::deleting(fn () => throw new LogicException('The commission ledger is append-only: entries are never deleted.'));
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<Member, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'buyer_member_id');
    }

    public function isHeld(?CarbonImmutable $at = null): bool
    {
        return $this->release_at->isAfter($at ?? CarbonImmutable::now());
    }
}
