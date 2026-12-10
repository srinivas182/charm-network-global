<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Comms\Broadcasts;
use App\Domain\Comms\Events;
use Illuminate\Console\Command;

/** Every few minutes: send scheduled announcements and event reminders. */
final class CommsTick extends Command
{
    protected $signature = 'cng:comms-tick';

    protected $description = 'Send scheduled announcements and event reminders';

    public function handle(Broadcasts $broadcasts, Events $events): int
    {
        $sent = $broadcasts->sendDue();
        $r = $events->remind();
        $this->info("Announcements sent: {$sent} · reminders: {$r['day']} day, {$r['hour']} hour");

        return self::SUCCESS;
    }
}
