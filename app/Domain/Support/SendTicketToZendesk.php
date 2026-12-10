<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** Mirrors a D14 ticket into Zendesk, with retries. The member never waits for this. */
final class SendTicketToZendesk implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public readonly int $ticketId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function handle(ZendeskClient $zendesk): void
    {
        $ticket = SupportTicket::query()->with('user')->find($this->ticketId);

        if ($ticket === null || $ticket->zendesk_id !== null || ! $zendesk->isConfigured()) {
            return;
        }

        try {
            $id = $zendesk->create($ticket);
        } catch (Throwable $e) {
            $ticket->forceFill(['sync_error' => mb_substr($e->getMessage(), 0, 255)])->save();

            throw $e;
        }

        $ticket->forceFill(['zendesk_id' => $id, 'status' => 'new', 'sync_error' => null, 'synced_at' => now()])->save();
    }
}
