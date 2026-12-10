<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\User;
use Throwable;

/** D14 tickets: open one, and refresh statuses from Zendesk. */
final class SupportDesk
{
    public function __construct(private readonly ZendeskClient $zendesk) {}

    /** @param array{category: string, subject: string, body: string, order_reference?: string|null} $data */
    public function open(User $user, array $data): SupportTicket
    {
        $ticket = SupportTicket::create([
            'user_id' => $user->id,
            'member_id' => $user->member?->id,
            'category' => $data['category'],
            'subject' => $data['subject'],
            'body' => $data['body'],
            'order_reference' => $data['order_reference'] ?? null,
        ]);

        SendTicketToZendesk::dispatch($ticket->id)->afterCommit();

        return $ticket;
    }

    /** Hourly: retries tickets that never reached Zendesk and copies statuses back. Returns tickets updated. */
    public function sync(): int
    {
        if (! $this->zendesk->isConfigured()) {
            return 0;
        }

        SupportTicket::query()->whereNull('zendesk_id')->where('created_at', '>', now()->subDays(30))->pluck('id')
            ->each(fn (int $id) => SendTicketToZendesk::dispatch($id));

        $updated = 0;

        SupportTicket::query()->whereNotNull('zendesk_id')->whereIn('status', SupportTicket::OPEN)
            ->chunkById(100, function ($tickets) use (&$updated): void {
                try {
                    $statuses = $this->zendesk->statuses(array_values($tickets->pluck('zendesk_id')->map(fn ($id): int => (int) $id)->all()));
                } catch (Throwable $e) {
                    report($e);

                    return;
                }

                foreach ($tickets as $ticket) {
                    $status = $statuses[(int) $ticket->zendesk_id] ?? null;

                    if ($status !== null && $status !== $ticket->status) {
                        $ticket->forceFill(['status' => $status, 'synced_at' => now()])->save();
                        $updated++;
                    }
                }
            });

        return $updated;
    }
}
