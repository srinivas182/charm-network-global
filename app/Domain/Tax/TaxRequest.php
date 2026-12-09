<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use App\Domain\Commerce\Address;
use App\Support\Money\Money;

final readonly class TaxRequest
{
    public function __construct(
        public string $customerCode,
        public Address $shipTo,
        public int $booksQuantity,
        public Money $books,
        public Money $shipping,
    ) {}
}
