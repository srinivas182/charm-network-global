<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Paymenture;

use App\Domain\Payouts\PaymentureProvider;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutProviders;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Sprint 29c · Monthly check that the payouts the platform recorded as paid through Paymenture match
 * Paymenture's own records (GET /transactions/tenant, type=payout, at most 30 days per request).
 * Paymenture reports completed payouts to US members as 1099-NEC income, so a mismatch here would
 * become a 1099 mismatch: staff see it on A12 before year end.
 */
final class PaymentureReconciliation
{
    public const CACHE_KEY = 'paymenture.reconciliation';

    public function __construct(private readonly PayoutProviders $providers, private readonly PlatformClock $clock) {}

    /**
     * @return array{month: string, ranAt: string, ours: array{count: int, cents: int}, theirs: array{count: int, cents: int},
     *     missingAtPaymenture: list<array{payout: int, member: int, cents: int}>, notInPlatform: list<array{reference: string, cents: int}>,
     *     amountMismatches: list<array{payout: int, oursCents: int, theirsCents: int}>}
     */
    public function run(string $month): array
    {
        $provider = $this->providers->real('paymenture');

        if (! $provider instanceof PaymentureProvider || ! $provider->isReady()) {
            throw new RuntimeException('Paymenture is not connected.');
        }

        $start = CarbonImmutable::parse($month.'-01', $this->clock->timezone())->startOfMonth();
        $end = $start->endOfMonth();

        // Theirs, in windows of at most 30 days.
        $theirs = [];
        for ($from = $start; $from->lessThanOrEqualTo($end); $from = $from->addDays(30)) {
            $to = $from->addDays(29)->min($end);
            foreach ($provider->tenantPayouts($from, $to) as $row) {
                $reference = (string) ($row['externalTransactionId'] ?? '');
                $key = $reference !== '' ? $reference : 'id:'.(string) ($row['transactionId'] ?? $row['id'] ?? count($theirs));
                $theirs[$key] = ['reference' => $key, 'cents' => $this->cents($row['amount'] ?? '0'), 'status' => strtolower((string) ($row['status'] ?? ''))];
            }
        }

        $theirsTotal = ['count' => count($theirs), 'cents' => (int) array_sum(array_column($theirs, 'cents'))];

        // Ours: payouts sent through Paymenture in the month (platform business dates).
        $ours = Payout::query()->whereIn('status', [Payout::SENT, Payout::PAID])
            ->whereHas('account', fn ($q) => $q->where('provider', 'paymenture'))
            ->whereBetween('created_at', [$start->utc(), $end->utc()])
            ->get(['id', 'member_id', 'amount_cents']);

        $missing = [];
        $mismatch = [];
        foreach ($ours as $payout) {
            $reference = PaymentureProvider::externalTransactionId($payout->id);
            if (! isset($theirs[$reference])) {
                $missing[] = ['payout' => $payout->id, 'member' => $payout->member_id, 'cents' => $payout->amount_cents];
            } elseif ($theirs[$reference]['cents'] !== $payout->amount_cents) {
                $mismatch[] = ['payout' => $payout->id, 'oursCents' => $payout->amount_cents, 'theirsCents' => $theirs[$reference]['cents']];
            }
            unset($theirs[$reference]);
        }

        $all = $theirs; // what is left was not sent by the platform
        $result = [
            'month' => $start->format('Y-m'),
            'ranAt' => now()->toIso8601String(),
            'ours' => ['count' => $ours->count(), 'cents' => (int) $ours->sum('amount_cents')],
            'theirs' => $theirsTotal,
            'missingAtPaymenture' => array_slice($missing, 0, 100),
            'notInPlatform' => array_slice(array_values(array_map(fn (array $t): array => ['reference' => $t['reference'], 'cents' => $t['cents']], $all)), 0, 100),
            'amountMismatches' => array_slice($mismatch, 0, 100),
        ];

        Cache::forever(self::CACHE_KEY, $result);

        return $result;
    }

    /** @return array<string, mixed>|null */
    public function latest(): ?array
    {
        $value = Cache::get(self::CACHE_KEY);

        return is_array($value) ? $value : null;
    }

    private function cents(mixed $amount): int
    {
        try {
            return Money::of(is_numeric($amount) ? (string) $amount : '0')->cents;
        } catch (Throwable) {
            return 0;
        }
    }
}
