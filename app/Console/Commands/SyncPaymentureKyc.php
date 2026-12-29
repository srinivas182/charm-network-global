<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Payouts\Paymenture\PaymentureCompliance;
use App\Domain\Payouts\Paymenture\PaymentureKyc;
use App\Domain\Payouts\Paymenture\RefreshPaymentureKyc;
use Illuminate\Console\Command;

/**
 * Sprint 29c · Paymenture has no webhook for hosted identity checks, so pending checks started in the
 * last 30 days are read back every hour (each on the queue, with retries).
 */
final class SyncPaymentureKyc extends Command
{
    protected $signature = 'cng:paymenture-kyc-sync';

    protected $description = 'Read pending Paymenture identity checks back from Paymenture';

    public function handle(PaymentureKyc $kyc): int
    {
        if (! $kyc->inUse() || ! $kyc->ready()) {
            $this->info('Paymenture is not the connected payout provider; nothing to check.');

            return self::SUCCESS;
        }

        $count = 0;
        PaymentureCompliance::query()->where('kyc_status', PaymentureCompliance::PENDING)
            ->where('kyc_started_at', '>=', now()->subDays(30))
            ->where(fn ($q) => $q->whereNull('kyc_checked_at')->orWhere('kyc_checked_at', '<=', now()->subMinutes(50)))
            ->orderBy('id')->chunkById(500, function ($records) use (&$count): void {
                foreach ($records as $record) {
                    RefreshPaymentureKyc::dispatch($record->member_id);
                    $count++;
                }
            });

        $this->info("Queued {$count} identity checks to read back.");

        return self::SUCCESS;
    }
}
