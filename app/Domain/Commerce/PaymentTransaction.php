<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $order_id
 * @property string $type
 * @property string $result
 * @property string|null $provider_transaction_id
 * @property string|null $response_code
 * @property string|null $message
 * @property int $amount_cents
 */
final class PaymentTransaction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer'];
    }
}
