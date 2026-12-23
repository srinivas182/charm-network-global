<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Members\Member;
use App\Domain\Shopify\ShopifyCustomers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Sprint 25h · Creates or updates one member's customer in the Shopify store, with retries. */
final class SyncShopifyCustomer implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 1800];

    public int $uniqueFor = 600;

    public function __construct(public readonly int $memberId) {}

    public function uniqueId(): string
    {
        return (string) $this->memberId;
    }

    public function handle(ShopifyCustomers $customers): void
    {
        if (! $customers->connected()) {
            return;
        }
        $member = Member::query()->with('user')->find($this->memberId);
        if ($member === null) {
            return;
        }

        // A store problem must never block joining or changing an email: the reason is kept on the
        // member (shopify_sync_error), the job tries again later, and the daily run picks up the rest.
        try {
            $customers->sync($member);
        } catch (Throwable $e) {
            report($e);
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);
            }
        }
    }
}
