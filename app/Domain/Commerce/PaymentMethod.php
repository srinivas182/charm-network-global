<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Members\Member;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A card saved in NMI's Customer Vault. Only the vault id and display details are kept.
 *
 * @property int $id
 * @property int $member_id
 * @property string $gateway
 * @property string $vault_id
 * @property string|null $brand
 * @property string|null $last4
 * @property string|null $expiry
 * @property bool $is_default
 */
final class PaymentMethod extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['vault_id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function label(): string
    {
        $brand = $this->brand !== null ? ucfirst($this->brand) : __('Card');

        return $this->expiry !== null
            ? __(':brand ending :last4, expires :expiry', ['brand' => $brand, 'last4' => $this->last4 ?? '····', 'expiry' => $this->expiry])
            : __(':brand ending :last4', ['brand' => $brand, 'last4' => $this->last4 ?? '····']);
    }
}
