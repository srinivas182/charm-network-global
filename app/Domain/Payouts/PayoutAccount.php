<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The member's account at the payout provider. Changing it needs an SMS code; the old row is
 * kept (replaced_at) so every payout shows where it went.
 *
 * @property int $id
 * @property int $member_id
 * @property string $provider
 * @property string $account_ref
 * @property string|null $provider_token
 * @property string|null $provider_error
 * @property CarbonImmutable $confirmed_at
 * @property CarbonImmutable|null $replaced_at
 * @property-read Member $member
 */
final class PayoutAccount extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'immutable_datetime', 'replaced_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function masked(): string
    {
        $ref = $this->account_ref;

        if (str_contains($ref, '@')) {
            [$name, $domain] = explode('@', $ref, 2);

            return mb_substr($name, 0, 2).'•••@'.$domain;
        }

        return '•••'.mb_substr($ref, -4);
    }
}
