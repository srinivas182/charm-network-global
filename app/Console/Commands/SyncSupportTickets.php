<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Support\SupportDesk;
use Illuminate\Console\Command;

final class SyncSupportTickets extends Command
{
    protected $signature = 'cng:support-sync';

    protected $description = 'Send waiting support tickets to Zendesk and copy their statuses back';

    public function handle(SupportDesk $desk): int
    {
        $this->info($desk->sync().' ticket status(es) updated.');

        return self::SUCCESS;
    }
}
