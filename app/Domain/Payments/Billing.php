<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Commerce\Address;

final readonly class Billing
{
    public function __construct(public string $email, public Address $address) {}
}
