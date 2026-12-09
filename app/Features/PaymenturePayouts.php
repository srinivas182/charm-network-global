<?php

declare(strict_types=1);

namespace App\Features;

/**
 * Release matured commissions to Paymenture automatically.
 * Off until Paymenture API and SSO are connected and tested (Week 4).
 */
final class PaymenturePayouts
{
    public function resolve(mixed $scope): bool
    {
        return false;
    }
}
