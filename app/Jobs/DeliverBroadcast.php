<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Comms\Broadcast;
use App\Domain\Comms\Broadcasts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Delivers a broadcast in the background (inbox entries and alerts). */
final class DeliverBroadcast implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $broadcastId) {}

    public function handle(Broadcasts $broadcasts): void
    {
        $b = Broadcast::query()->find($this->broadcastId);
        if ($b !== null && $b->status === Broadcast::SENT) {
            $broadcasts->deliver($b);
        }
    }
}
