<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Webhooks\ReleasedCommissions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Every 15 minutes: commission.released webhooks; daily clean-up of API logs and deliveries older than 90 days. */
final class ApiTick extends Command
{
    protected $signature = 'cng:api-tick';

    protected $description = 'Send commission.released webhooks and prune old API and webhook logs';

    public function handle(ReleasedCommissions $released): int
    {
        $sent = $released->run();
        $old = now()->subDays(90);
        $pruned = DB::table('api_requests')->where('created_at', '<', $old)->delete()
            + DB::table('webhook_deliveries')->where('created_at', '<', $old)->whereIn('status', ['delivered', 'failed'])->delete();
        $this->info("commission.released events: {$sent}; old log rows removed: {$pruned}");

        return self::SUCCESS;
    }
}
