<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Paymenture;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sprint 29c · Reads one member's identity check status back from Paymenture (no webhook for this flow). */
final class RefreshPaymentureKyc implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $memberId) {}

    public function uniqueId(): string
    {
        return (string) $this->memberId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 600];
    }

    public function handle(PaymentureKyc $kyc): void
    {
        $record = PaymentureCompliance::query()->where('member_id', $this->memberId)->first();

        if ($record !== null && $kyc->inUse()) {
            $kyc->refresh($record);
        }
    }
}
