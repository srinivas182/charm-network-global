<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Markets\ExchangeRates;
use App\Support\Money\Money;

/**
 * The priced lines of an order before payment: what the order summary shows and
 * exactly what is charged.
 */
final readonly class Quote
{
    /**
     * @param  list<array{kind: string, description: string, quantity: int, amount_cents: int, commissionable: bool}>  $lines
     */
    public function __construct(
        public array $lines,
        public int $booksQuantity,
        public Money $tax,
        public bool $dutiesNotice = false,
        /** @var array{currency: string, decimals: int, microPerUsd: int, asOf: string}|null */
        public ?array $fx = null,
    ) {}

    public function sum(string ...$kinds): Money
    {
        $cents = 0;

        foreach ($this->lines as $line) {
            if ($kinds === [] || in_array($line['kind'], $kinds, true)) {
                $cents += $line['amount_cents'];
            }
        }

        return Money::cents($cents);
    }

    public function total(): Money
    {
        return $this->sum()->plus($this->tax);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'lines' => $this->lines,
            'tax_cents' => $this->tax->cents,
            'total_cents' => $this->total()->cents,
            // Import duties and taxes may be due on delivery (countries where CNG does not charge tax).
            'duties_notice' => $this->dutiesNotice,
            // Approximate total in the buyer's currency, for display only. Charged in US dollars.
            'local' => $this->fx === null ? null : [
                'currency' => $this->fx['currency'],
                'decimals' => $this->fx['decimals'],
                'minor' => ExchangeRates::localMinor($this->total()->cents, $this->fx['microPerUsd'], $this->fx['decimals']),
            ],
        ];
    }
}
