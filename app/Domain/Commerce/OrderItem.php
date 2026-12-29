<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property string $kind
 * @property string $description
 * @property int $quantity
 * @property int $amount_cents
 * @property bool $commissionable
 */
final class OrderItem extends Model
{
    public const BOOKS = 'books';

    public const SHIPPING = 'shipping';

    public const JOIN_FEE = 'join_fee';

    public const LUMP_SUM = 'lump_sum';

    public const INSTALMENT = 'instalment';

    /** Sprint 29e · One month of monthly membership. */
    public const MONTHLY_FEE = 'monthly_fee';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'quantity' => 'integer', 'commissionable' => 'boolean'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
