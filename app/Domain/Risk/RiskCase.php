<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use App\Domain\Members\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One suspicious pattern (e.g. "three members use the same card") with its evidence. A person
 * decides: clear it (genuine, e.g. family) or confirm it. Payouts of the members involved are
 * held while a holding case is open or confirmed; commissions themselves are never changed.
 *
 * @property int $id
 * @property string $rule
 * @property string $fingerprint
 * @property string $severity
 * @property string $status
 * @property bool $hold
 * @property string $summary
 * @property array<string, mixed> $evidence
 * @property int $amount_cents
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $decider
 * @property-read Collection<int, Member> $members
 */
final class RiskCase extends Model
{
    public const OPEN = 'open';

    public const CLEARED = 'cleared';

    public const CONFIRMED = 'confirmed';

    public const HIGH = 'high';

    public const MEDIUM = 'medium';

    public const RULES = [
        'shared_tax_id' => 'Same tax number (SSN/EIN) on more than one account',
        'shared_card' => 'Same card on more than one account',
        'shared_device' => 'Same browser/device used by several accounts',
        'shared_address' => 'Same shipping address on several accounts',
        'self_referral' => 'Linked accounts in the same upline: possible self-referral',
        'chargebacks' => 'Repeated chargebacks',
        'join_burst' => 'Several accounts joined from one device in a short time',
        'retail_disputed' => 'A customer said they did not make a recorded retail sale',
        'shared_retail_customer' => 'Same retail customer email on several members\' receipts',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'hold' => 'boolean', 'evidence' => 'array', 'amount_cents' => 'integer',
            'first_seen_at' => 'immutable_datetime', 'last_seen_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsToMany<Member, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'risk_case_members');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function holdsPayouts(): bool
    {
        return $this->hold && in_array($this->status, [self::OPEN, self::CONFIRMED], true);
    }
}
