<?php

declare(strict_types=1);

namespace App\Domain\Compliance;

use App\Domain\Members\Member;
use App\Support\Clock\BusinessDateCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a member's monthly retail sales log (anti-inventory-loading, M12).
 *
 * @property int $id
 * @property int $member_id
 * @property CarbonImmutable $sold_on
 * @property string $customer_name
 * @property string $items
 * @property int $amount_cents
 * @property string $payment_method
 * @property string|null $confirmation
 * @property string|null $customer_email
 * @property string|null $product
 * @property int|null $quantity
 * @property CarbonImmutable|null $certified_at
 * @property string|null $certification_version
 * @property string|null $certified_ip
 * @property string|null $receipt_status
 * @property string|null $receipt_token_hash
 * @property CarbonImmutable|null $receipt_sent_at
 * @property CarbonImmutable|null $receipt_answered_at
 */
final class RetailSale extends Model
{
    /** Sprint 25c · Honesty Receipt states (null: recorded before receipts existed). */
    public const AWAITING = 'awaiting';

    public const VERIFIED = 'verified';

    public const DISPUTED = 'disputed';

    public const UNCONFIRMED = 'unconfirmed';

    public const PRODUCTS = ['book', 'clothing'];

    public const PAYMENT_METHODS = ['cash', 'check', 'money_order', 'card'];

    protected $guarded = ['id'];

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    protected $hidden = ['receipt_token_hash'];

    protected function casts(): array
    {
        return [
            'sold_on' => BusinessDateCast::class, 'amount_cents' => 'integer', 'quantity' => 'integer',
            'certified_at' => 'immutable_datetime', 'receipt_sent_at' => 'immutable_datetime', 'receipt_answered_at' => 'immutable_datetime',
        ];
    }
}
