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
        return trim(($this->brand !== null ? ucfirst($this->brand) : 'Card').' ending '.($this->last4 ?? '····').($this->expiry !== null ? ', expires '.$this->expiry : ''));
    }
}
