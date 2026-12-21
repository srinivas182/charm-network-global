<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Integrations\IntegrationNotConfigured;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sprint 24b · The automatic payout run. On the scheduled day the daily run drafts the batch
 * (same gates as always: tax form, ID check, minimum, risk holds, negative balance), then
 * approves automatically every payout that is
 *  - at or under the per-member automatic limit, and
 *  - covered by the money Finance has recorded as funded at the provider,
 * longest-waiting members first. Everything else stays in the draft for Finance to approve
 * on A7 as before. Every run is audited as "Automatic payout run".
 */
final class AutoPayoutRun
{
    public function __construct(
        private readonly AutoPayoutSettings $settings,
        private readonly PayoutService $payouts,
        private readonly AuditLogger $audit,
        private readonly PlatformClock $clock,
    ) {}

    /**
     * @return array{ran: bool, paid: int, paidCents: int, leftForFinance: int, note: string}
     */
    public function runIfDue(?CarbonImmutable $today = null): array
    {
        $today ??= $this->clock->today();

        if (! $this->settings->isDue($today)) {
            return ['ran' => false, 'paid' => 0, 'paidCents' => 0, 'leftForFinance' => 0, 'note' => 'Not a payout day.'];
        }

        return $this->run($today);
    }

    /**
     * @return array{ran: bool, paid: int, paidCents: int, leftForFinance: int, note: string}
     */
    public function run(CarbonImmutable $today): array
    {
        $this->payouts->draft();
        $s = $this->settings->get();

        $split = DB::transaction(function () use ($s): array {
            $draft = PayoutBatch::query()->where('status', PayoutBatch::DRAFT)->where('automatic', false)->lockForUpdate()->with('payouts')->first();

            if ($draft === null || $draft->payouts->isEmpty()) {
                return ['batch' => null, 'left' => 0];
            }

            $lastPaid = DB::table('payouts')->whereIn('member_id', $draft->payouts->pluck('member_id'))->where('status', Payout::PAID)
                ->groupBy('member_id')->pluck(DB::raw('MAX(updated_at)'), 'member_id')->all();
            $queue = $draft->payouts->sortBy(fn (Payout $p): string => ($lastPaid[$p->member_id] ?? '0000').'|'.str_pad((string) $p->member_id, 12, '0', STR_PAD_LEFT));
            $budget = $s['funded_cents'];
            $chosen = [];

            foreach ($queue as $p) {
                if ($p->amount_cents > $s['auto_limit_cents'] || $p->amount_cents > $budget) {
                    continue;
                }
                $chosen[] = $p->id;
                $budget -= $p->amount_cents;
            }

            if ($chosen === []) {
                return ['batch' => null, 'left' => $draft->payouts->count()];
            }

            $auto = PayoutBatch::create(['provider' => $draft->provider, 'automatic' => true]);
            Payout::query()->whereIn('id', $chosen)->update(['payout_batch_id' => $auto->id]);

            foreach ([$auto, $draft] as $b) {
                $b->forceFill(['count' => $b->payouts()->count(), 'total_cents' => (int) $b->payouts()->sum('amount_cents')])->save();
            }

            return ['batch' => $auto, 'left' => $draft->count];
        });

        /** @var PayoutBatch|null $batch */
        $batch = $split['batch'];
        $left = (int) $split['left'];
        $note = $s['funded_cents'] === 0 ? 'No funding recorded: Finance adds funding on A7.' : '';

        if ($batch !== null) {
            try {
                $batch = $this->payouts->approve($batch, 'AUTO-'.$today->toDateString(), null);
            } catch (IntegrationNotConfigured|InvalidArgumentException $e) {
                // The payouts go back to the draft for Finance; nothing left the wallets.
                DB::transaction(function () use ($batch): void {
                    $draft = PayoutBatch::query()->where('status', PayoutBatch::DRAFT)->where('automatic', false)->first();
                    if ($draft !== null) {
                        Payout::query()->where('payout_batch_id', $batch->id)->update(['payout_batch_id' => $draft->id]);
                        $draft->forceFill(['count' => $draft->payouts()->count(), 'total_cents' => (int) $draft->payouts()->sum('amount_cents')])->save();
                    }
                    $batch->forceFill(['status' => PayoutBatch::CANCELLED, 'count' => 0, 'total_cents' => 0])->save();
                });
                $this->settings->afterRun($today, 0);
                $this->audit->record('payouts.auto_run', $batch, 'Automatic payout run stopped: '.$e->getMessage(), ['left_for_finance' => $left + $batch->count]);

                return ['ran' => true, 'paid' => 0, 'paidCents' => 0, 'leftForFinance' => $left, 'note' => $e->getMessage()];
            }
        }

        $paidCents = $batch->total_cents ?? 0;
        $this->settings->afterRun($today, $paidCents);
        $this->audit->record('payouts.auto_run', $batch ?? AutoPayoutSettings::KEY, 'Automatic payout run', [
            'paid' => $batch->count ?? 0,
            'total' => Money::cents($paidCents)->format(),
            'left_for_finance' => $left,
            'funding_left' => Money::cents(max(0, $s['funded_cents'] - $paidCents))->format(),
        ]);

        return ['ran' => true, 'paid' => $batch->count ?? 0, 'paidCents' => $paidCents, 'leftForFinance' => $left, 'note' => $note];
    }
}
