<?php

declare(strict_types=1);

namespace App\Domain\Markets;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A country CNG has opened (or is preparing). Prices and commissions stay in US dollars everywhere;
 * a market only decides who may join and order, shipping, tax handling, payouts and local terms.
 *
 * @property string $country
 * @property string $status
 * @property int|null $shipping_cents
 * @property string $tax_mode
 * @property list<string> $payout_providers
 * @property array<string, bool> $checklist
 * @property array{en?: string, es?: string}|null $terms
 * @property string|null $terms_version
 * @property string|null $notes
 * @property CarbonImmutable|null $opened_at
 */
final class Market extends Model
{
    public const OPEN = 'open';

    public const CLOSED = 'closed';

    /** Sales tax worked out by Avalara (the US, and other countries Avalara covers for CNG). */
    public const SALES_TAX = 'sales_tax';

    /** No tax charged at checkout; the buyer is told import duties and taxes may be due on delivery. */
    public const DUTIES_NOTICE = 'duties_notice';

    public const CHECKLIST = [
        'legal_review' => 'A lawyer confirmed direct selling and this compensation plan are lawful here',
        'documents' => 'Agreement, income disclosure, and privacy wording for this country are ready',
        'shipping' => 'Lulu ships here and the shipping price is set',
        'tax' => 'Tax handling is decided (sales tax by Avalara, or buyer pays import duties)',
        'payouts' => 'Members here can receive payouts with the provider CNG uses',
    ];

    protected $primaryKey = 'country';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payout_providers' => 'array', 'checklist' => 'array', 'terms' => 'array', 'opened_at' => 'immutable_datetime', 'shipping_cents' => 'integer'];
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function checklistComplete(): bool
    {
        foreach (array_keys(self::CHECKLIST) as $item) {
            if (($this->checklist[$item] ?? false) !== true) {
                return false;
            }
        }

        return true;
    }

    public function termsIn(string $locale): ?string
    {
        $terms = $this->terms ?? [];
        $text = $terms[$locale] ?? $terms['en'] ?? null;

        return is_string($text) && trim($text) !== '' ? $text : null;
    }
}
