<?php

declare(strict_types=1);

namespace App\Domain\Compliance;

use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An identity document for KYC review. Images are encrypted on the private disk and shown
 * only to staff with the KYC review permission.
 *
 * @property int $id
 * @property int $member_id
 * @property string $status
 * @property string $document_type
 * @property string $front_path
 * @property string|null $back_path
 * @property string|null $review_note
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $created_at
 * @property-read Member $member
 */
final class KycCheck extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
