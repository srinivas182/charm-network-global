<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Markets\ExchangeRates;
use Illuminate\Console\Command;

final class FxRefresh extends Command
{
    protected $signature = 'cng:fx-refresh';

    protected $description = 'Fetch exchange rates for showing approximate local amounts (display only)';

    public function handle(ExchangeRates $rates): int
    {
        $this->info('Rates stored: '.$rates->refresh());

        return self::SUCCESS;
    }
}
