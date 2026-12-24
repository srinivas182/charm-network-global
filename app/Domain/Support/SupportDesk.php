<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\User;
use App\Notifications\SupportReplied;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/** D14 tickets: open one, and refresh statuses from Zendesk. */
final class SupportDesk
{
    public function __construct(private readonly ZendeskClient $zendesk, private readonly AuditLogger $audit) {}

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

    /**
     * A27 · staff answer a ticket. The member is told by alert and email (always: they asked for help)
     * and sees the answer on D14. Audited with the reason "Support reply".
     */
    public function reply(User $staff, SupportTicket $ticket, string $body, string $status = 'pending'): SupportTicketReply
    {
        if (! in_array($status, SupportTicket::STAFF_STATUSES, true)) {
            throw new InvalidArgumentException('Choose a valid status.');
        }

        $reply = DB::transaction(function () use ($staff, $ticket, $body, $status): SupportTicketReply {
            $reply = $ticket->replies()->create(['user_id' => $staff->id, 'from_staff' => true, 'body' => trim($body)]);
            $ticket->forceFill(['status' => $status, 'last_reply_at' => now(), 'waiting_on_staff' => $status === 'open'])->save();

            return $reply;
        });

        $this->audit->record('support.replied', $ticket, 'Support reply', ['reference' => $ticket->reference(), 'status' => $status], $staff);
        $ticket->user->notify((new SupportReplied($ticket->reference(), $ticket->subject, $reply->body))->afterCommit());

        return $reply;
    }

    /** A27 · staff change the status without writing (for example, close a duplicate). Needs a reason. */
    public function setStatus(User $staff, SupportTicket $ticket, string $status, string $reason): void
    {
        if (! in_array($status, SupportTicket::STAFF_STATUSES, true)) {
            throw new InvalidArgumentException('Choose a valid status.');
        }

        $from = $ticket->status;
        $ticket->forceFill(['status' => $status, 'waiting_on_staff' => $status === 'open'])->save();
        $this->audit->record('support.status_changed', $ticket, $reason, ['reference' => $ticket->reference(), 'from' => $from, 'to' => $status], $staff);
    }

    /** D14 · the member adds to their own ticket; it opens again and waits for staff. */
    public function memberReply(User $member, SupportTicket $ticket, string $body): SupportTicketReply
    {
        if ($ticket->user_id !== $member->id) {
            throw new InvalidArgumentException('You can only reply to your own tickets.');
        }

        return DB::transaction(function () use ($member, $ticket, $body): SupportTicketReply {
            $reply = $ticket->replies()->create(['user_id' => $member->id, 'from_staff' => false, 'body' => trim($body)]);
            $ticket->forceFill(['status' => 'open', 'last_reply_at' => now(), 'waiting_on_staff' => true])->save();

            return $reply;
        });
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
