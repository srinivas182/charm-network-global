<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Alerts\CycleAlerts;
use App\Domain\Commerce\AnnualFees;
use App\Domain\Commerce\Autoship;
use App\Domain\Compliance\HonestyReceipts;
use App\Domain\Cycles\CycleEngine;
use App\Domain\Payouts\AutoPayoutRun;
use App\Domain\Payouts\PayoutService;
use App\Domain\Recognition\Recognition;
use App\Domain\Risk\RiskScanner;
use App\Domain\Settings\PlatformSetting;
use App\Domain\Shopify\ShopifyCustomers;
use App\Support\Clock\PlatformClock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The nightly business run, in the platform time zone. Scheduled hourly; it does the
 * work once per business day, shortly after midnight, so a time-zone change or a
 * missed hour never skips or doubles a day. Every step is safe to re-run.
 *
 * Order matters: cycles close first, so a renewal charged today counts for the new cycle.
 */
final class RunDaily extends Command
{
    protected $signature = 'cng:daily {--force : Run even if today has already been done}';

    protected $description = 'Close cycles, forfeit expired restarts, charge auto-ships and installments, send reminders, and reconcile Shopify';

    public function handle(PlatformClock $clock, CycleEngine $cycles, Autoship $autoship, AnnualFees $fees): int
    {
        $today = $clock->today();
        $key = 'daily_run_on';
        $last = PlatformSetting::query()->find($key)?->value['date'] ?? null;

        if (! $this->option('force') && $last === $today->toDateString()) {
            $this->info("Already done for {$today->toDateString()}.");

            return self::SUCCESS;
        }

        $lock = Cache::lock('cng:daily', 3600);

        if (! $lock->get()) {
            $this->warn('Another run is in progress.');

            return self::SUCCESS;
        }

        try {
            $closed = $cycles->closeEndedCycles($today);
            $forfeited = $cycles->forfeitExpired($today);
            $renewals = $autoship->runDue($today);
            $feeRun = $fees->collectDue($today);
            $reminders = $autoship->sendUpcomingReminders($today) + $cycles->sendRestartReminders($today) + app(CycleAlerts::class)->send($today);

            try {
                app(HonestyReceipts::class)->expireUnanswered(); // 25c: receipts unanswered after 30 days
                $reminders += app(HonestyReceipts::class)->remind($today); // 25c: monthly and urgent reminders
            } catch (Throwable $e) {
                report($e);
            }

            try {
                app(Recognition::class)->evaluateAll(); // badges from closed cycles
            } catch (Throwable $e) {
                report($e);
            }

            try {
                app(RiskScanner::class)->scanAll(); // fraud checks before payouts are drafted
            } catch (Throwable $e) {
                report($e);
            }

            try {
                $draft = app(PayoutService::class)->draft();
                Cache::put('payouts.blocked', $draft['blocked'], now()->addDay());
            } catch (Throwable $e) {
                report($e);
            }

            $autoPayouts = ['ran' => false, 'paid' => 0, 'paidCents' => 0, 'leftForFinance' => 0, 'note' => ''];
            try {
                $autoPayouts = app(AutoPayoutRun::class)->runIfDue($today); // 24b: on the scheduled day only
            } catch (Throwable $e) {
                report($e);
            }

            try {
                app(ShopifyCustomers::class)->queueDue(); // 25h: members as store customers (backfill and tags)
            } catch (Throwable $e) {
                report($e);
            }

            try {
                $this->call('cng:shopify-reconcile');
            } catch (Throwable $e) {
                report($e);
            }

            PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => ['date' => $today->toDateString(), 'at' => now()->toIso8601String()]]);

            $this->table(['Step', 'Result'], [
                ['Cycles rolled / dormant', "{$closed['rolled']} / {$closed['dormant']}"],
                ['Forfeited', (string) $forfeited],
                ['Auto-ships approved / declined', "{$renewals['approved']} / {$renewals['declined']}"],
                ['Installments paid / failed', "{$feeRun['paid']} / {$feeRun['failed']}"],
                ['Reminders sent', (string) $reminders],
                ['Automatic payouts', $autoPayouts['ran'] ? "{$autoPayouts['paid']} sent, {$autoPayouts['leftForFinance']} left for Finance" : 'not a payout day'],
            ]);
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
