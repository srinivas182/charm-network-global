<?php

declare(strict_types=1);

namespace App\Domain\Compliance;

use App\Domain\Members\Member;
use App\Support\Clock\BusinessDateCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * W-9 (US persons) or W-8BEN (non-US). The TIN is encrypted; only its last four digits are
 * ever shown. A new submission replaces the previous one.
 *
 * @property int $id
 * @property int $member_id
 * @property string $form
 * @property string $status
 * @property string $legal_name
 * @property string|null $business_name
 * @property string|null $tax_classification
 * @property string $tin_type
 * @property string|null $tin
 * @property string|null $tin_last4
 * @property string|null $tin_hash keyed hash of the TIN, to find accounts sharing one (Sprint 14)
 * @property string $country
 * @property array<string, string> $address
 * @property CarbonImmutable|null $date_of_birth
 * @property string $signed_name
 * @property CarbonImmutable $signed_at
 * @property string|null $review_note
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $created_at
 * @property-read Member $member
 */
final class TaxForm extends Model
{
    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const REPLACED = 'replaced';

    protected $guarded = ['id'];

    protected $hidden = ['tin', 'tin_hash'];

    protected static function booted(): void
    {
        // Keep the hash in step with the TIN, whichever path saves the form.
        self::saving(function (self $form): void {
            if ($form->isDirty('tin')) {
                $form->tin_hash = self::fingerprint($form->tin);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'tin' => 'encrypted',
            'address' => 'array',
            'date_of_birth' => BusinessDateCast::class,
            'signed_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** Keyed fingerprint of a tax number, to find the same number on two accounts without decrypting. */
    public static function fingerprint(?string $tin): ?string
    {
        $clean = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $tin) ?? '');

        return $clean === '' ? null : hash_hmac('sha256', $clean, (string) config('app.key'));
    }
}
