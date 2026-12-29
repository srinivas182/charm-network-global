<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use App\Domain\Cycles\MemberCycle;
use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A clothing order synced from billyisaac.shop (A5).
 *
 * @property int $id
 * @property int $shopify_order_id
 * @property string $name
 * @property string|null $email
 * @property int|null $buyer_member_id
 * @property int|null $credited_member_id
 * @property string $attribution
 * @property int $volume_cents
 * @property int $refunded_cents
 * @property string $status
 * @property string|null $financial_status
 * @property string|null $fulfillment_status
 * @property int $excluded_cents
 * @property list<string>|null $vendors
 * @property string|null $ref
 * @property int|null $cycle_id
 * @property CarbonImmutable $ordered_at
 * @property-read Member|null $buyer
 * @property-read Member|null $credited
 * @property-read MemberCycle|null $cycle
 * @property-read Collection<int, ShopifyShipment> $shipments
 */
final class ShopifyOrder extends Model
{
    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    /** The buyer is a member: their own purchase, counted for their clothing rank. */
    public const BY_MEMBER_EMAIL = 'member_email';

    /** A retail customer arrived through a member's link (?ref= stored on the cart). */
    public const BY_CART_REF = 'cart_ref';

    public const BY_ASSIGNMENT = 'assigned';

    public const NONE = 'none';

    protected $guarded = ['id'];

    protected $attributes = ['refunded_cents' => 0, 'status' => self::PAID, 'attribution' => self::NONE];

    protected function casts(): array
    {
        return ['ordered_at' => 'immutable_datetime', 'volume_cents' => 'integer', 'refunded_cents' => 'integer', 'excluded_cents' => 'integer', 'vendors' => 'array'];
    }

    /** @return BelongsTo<Member, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'buyer_member_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function credited(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'credited_member_id');
    }

    /** @return HasMany<ShopifyShipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(ShopifyShipment::class, 'shopify_order_id')->orderBy('shipped_at');
    }

    /** Sprint 29g · Delivery state worked out from the packages (needs `shipments` loaded). */
    public function trackingState(): string
    {
        return OrderTracking::state($this, $this->shipments);
    }

    /** @return BelongsTo<MemberCycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(MemberCycle::class);
    }
}
