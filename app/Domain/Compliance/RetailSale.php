<?php

declare(strict_types=1);

namespace App\Domain\Compliance;

use App\Support\Clock\BusinessDateCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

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
 */
final class RetailSale extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sold_on' => BusinessDateCast::class, 'amount_cents' => 'integer'];
    }
}
