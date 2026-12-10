<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Payouts\PayoutStatusSync;
use Illuminate\Console\Command;

final class SyncPayoutStatuses extends Command
{
    protected $signature = 'cng:payouts-sync';

    protected $description = 'Read back the status of payouts sent to PayQuicker and settle them';

    public function handle(PayoutStatusSync $sync): int
    {
        $this->info($sync->run().' payout(s) settled.');

        return self::SUCCESS;
    }
}
