<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Members\Member;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A platform order (Books, annual fees, or both in one join payment). Each NMI charge
 * carries the order reference (CNG-…), so platform charges are easy to tell apart
 * from Shopify charges on the same merchant account.
 *
 * @property array<string, string>|null $ship_to
 * @property int $id
 * @property string $reference
 * @property string $idempotency_key
 * @property int|null $member_id
 * @property string $source
 * @property string $status
 * @property int $books_quantity
 * @property int $subtotal_cents
 * @property int $shipping_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property string $currency
 * @property string $tax_status
 * @property string|null $tax_document_code
 * @property string|null $email
 * @property int|null $payment_method_id
 * @property int|null $subscription_id
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $refunded_at
 * @property string|null $gateway
 * @property string|null $provider_transaction_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $attested_at
 * @property string|null $attestation_version
 * @property-read Member|null $member
 * @property-read Collection<int, OrderItem> $items
 * @property-read Fulfilment|null $fulfilment
 */
final class Order extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_VOIDED = 'voided';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_CHARGED_BACK = 'charged_back';

    public const SOURCE_JOIN = 'join';

    public const SOURCE_ONE_TIME = 'one_time';

    public const SOURCE_AUTOSHIP = 'autoship';

    public const SOURCE_FEE = 'fee';

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'books_quantity' => 0,
        'subtotal_cents' => 0,
        'shipping_cents' => 0,
        'tax_cents' => 0,
        'total_cents' => 0,
        'tax_status' => 'none',
    ];

    protected function casts(): array
    {
        return [
            'ship_to' => 'array',
            'paid_at' => 'immutable_datetime',
            'attested_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
            'books_quantity' => 'integer',
            'subtotal_cents' => 'integer',
            'shipping_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<PaymentTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /** @return HasOne<Fulfilment, $this> */
    public function fulfilment(): HasOne
    {
        return $this->hasOne(Fulfilment::class);
    }

    public function total(): Money
    {
        return Money::cents($this->total_cents);
    }

    public function hasBooks(): bool
    {
        return $this->books_quantity > 0;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function subtotalFor(string $kind): int
    {
        return (int) $this->items->where('kind', $kind)->sum('amount_cents');
    }

    public static function newReference(): string
    {
        return 'CNG-'.strtoupper(bin2hex(random_bytes(5)));
    }
}
