<?php

declare(strict_types=1);

namespace App\Domain\Members;

use App\Domain\Commerce\PaymentMethod;
use App\Domain\Commerce\Subscription;
use App\Domain\Compliance\RetailSale;
use App\Domain\Cycles\MemberCycle;
use App\Models\User;
use App\Support\Clock\BusinessDateCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A distributor. The primary key IS the member ID people see (root 3333).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $sponsor_id
 * @property string|null $username
 * @property string $status
 * @property string|null $country
 * @property string|null $annual_plan
 * @property CarbonImmutable $joined_at
 * @property CarbonImmutable|null $activated_at
 * @property-read User $user
 * @property-read Member|null $sponsor
 * @property CarbonImmutable|null $cycle_anchor_at
 * @property CarbonImmutable|null $dormant_at
 * @property CarbonImmutable|null $restart_deadline
 * @property CarbonImmutable|null $forfeited_at
 * @property-read Subscription|null $subscription
 * @property string|null $shopify_customer_id
 * @property string|null $shopify_email
 * @property bool $shopify_tagged
 * @property CarbonImmutable|null $shopify_synced_at
 * @property string|null $shopify_sync_error
 * @property string|null $shopify_discount_code
 * @property string|null $shopify_discount_id
 * @property bool $shopify_discount_active
 */
final class Member extends Model
{
    /** Joined, first paid Books purchase not yet made (payment arrives in Week 2). */
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DORMANT = 'dormant';

    public const STATUS_FORFEITED = 'forfeited';

    public const STATUS_CANCELLED = 'cancelled';

    public const PLAN_LUMP_SUM = 'lump_sum';

    public const PLAN_INSTALMENTS = 'instalments';

    /** Sprint 29e · Monthly membership instead of the annual fee (offered once CNG sets the amount). */
    public const PLAN_MONTHLY = 'monthly';

    protected $table = 'members';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'joined_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
            'cycle_anchor_at' => 'immutable_datetime',
            'dormant_at' => 'immutable_datetime',
            'restart_deadline' => BusinessDateCast::class,
            'forfeited_at' => 'immutable_datetime',
            'shopify_tagged' => 'boolean',
            'shopify_discount_active' => 'boolean',
            'shopify_synced_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Member, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'sponsor_id');
    }

    /** @return HasMany<Member, $this> */
    public function directs(): HasMany
    {
        return $this->hasMany(self::class, 'sponsor_id');
    }

    /** @return HasMany<RetailSale, $this> */
    public function retailSales(): HasMany
    {
        return $this->hasMany(RetailSale::class);
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** @return HasMany<PaymentMethod, $this> */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class);
    }

    public function defaultPaymentMethod(): ?PaymentMethod
    {
        return $this->paymentMethods()->where('is_default', true)->latest('id')->first();
    }

    /** @return HasMany<MemberCycle, $this> */
    public function cycles(): HasMany
    {
        return $this->hasMany(MemberCycle::class);
    }

    public function openCycle(): ?MemberCycle
    {
        return $this->cycles()->whereNull('closed_at')->latest('number')->first();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isDormant(): bool
    {
        return $this->status === self::STATUS_DORMANT;
    }

    public function isRoot(): bool
    {
        return $this->sponsor_id === null;
    }

    /** Can this member's link still place new members under them? */
    public function canSponsor(): bool
    {
        return ! in_array($this->status, [self::STATUS_FORFEITED, self::STATUS_CANCELLED], true);
    }

    /** The personal link path: friendly name when chosen, otherwise the ID. */
    public function linkSlug(): string
    {
        return $this->username ?? (string) $this->id;
    }

    /** Sprint 25d · The member's personal Shopify discount code (20%): the same code everywhere. */
    public function discountCode(): string
    {
        return 'CNG-'.$this->id;
    }

    /**
     * Sprint 25d · The store link a member shares (and uses themselves). With an active personal code it
     * opens the store with the 20% discount already applied and the member's link remembered; without
     * one it is the plain link.
     */
    public function shopLink(): string
    {
        $shop = rtrim((string) config('cng.shop_url'), '/');
        $plain = '/?ref='.$this->linkSlug();

        return $this->shopify_discount_active && $this->shopify_discount_code !== null
            ? $shop.'/discount/'.rawurlencode($this->shopify_discount_code).'?redirect='.rawurlencode($plain)
            : $shop.$plain;
    }
}
