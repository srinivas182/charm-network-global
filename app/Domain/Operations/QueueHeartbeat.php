<?php

declare(strict_types=1);

namespace App\Domain\Operations;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

/** Dispatched every minute by the scheduler; proves a queue worker is running. */
final class QueueHeartbeat implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(): void
    {
        Cache::put('heartbeat.queue', now()->toIso8601String(), now()->addDay());
    }
}
