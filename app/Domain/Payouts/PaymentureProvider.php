<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Integrations\Provider;

final class PaymentureProvider extends PendingApiProvider
{
    protected function provider(): Provider
    {
        return Provider::Paymenture;
    }
}
