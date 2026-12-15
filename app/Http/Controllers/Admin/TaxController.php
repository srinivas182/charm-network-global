<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Commerce\Order;
use App\Domain\Compliance\TaxForm;
use App\Domain\Tax\NecReport;
use App\Http\Auth\StepUpCode;
use App\Models\User;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A12 · Tax: sales tax collected on Books orders by state (Avalara), the tax-form picture,
 * and the year-end 1099-NEC list and export.
 */
final class TaxController
{
    public function index(Request $request, NecReport $nec, PlatformClock $clock): Response
    {
        $current = (int) $clock->today()->format('Y');
        $year = (int) $request->query('year', (string) $current);
        $year = $year >= 2026 && $year <= $current + 1 ? $year : $current;
        $tz = $clock->timezone();
        $start = CarbonImmutable::parse("{$year}-01-01", $tz)->utc();
        $end = CarbonImmutable::parse("{$year}-12-31 23:59:59", $tz)->utc();

        $state = DB::connection()->getDriverName() === 'sqlite' ? "json_extract(ship_to, '$.region')" : "JSON_UNQUOTE(JSON_EXTRACT(ship_to, '$.region'))";
        $byState = Order::query()->where('status', Order::STATUS_PAID)->whereBetween('paid_at', [$start, $end])
            ->selectRaw("{$state} as state, COUNT(*) as orders, SUM(subtotal_cents + shipping_cents) as sales, SUM(tax_cents) as tax")
            ->groupBy('state')->orderByDesc('tax')->get()
            ->map(fn (Order $r): array => ['state' => (string) ($r->getAttribute('state') ?? '—'), 'orders' => (int) $r->getAttribute('orders'), 'salesCents' => (int) $r->getAttribute('sales'), 'taxCents' => (int) $r->getAttribute('tax')])->all();

        $taxStatus = Order::query()->whereBetween('paid_at', [$start, $end])->whereIn('tax_status', ['failed', 'void_failed'])->count();
        $rows = $nec->rows($year);
        $threshold = $nec->threshold($year);

        return Inertia::render('admin/tax', [
            'year' => $year,
            'years' => range(2026, $current),
            'salesTax' => [
                'byState' => $byState,
                'taxCents' => array_sum(array_column($byState, 'taxCents')),
                'needsAttention' => $taxStatus,
            ],
            'forms' => [
                'w9Approved' => TaxForm::query()->where(['form' => 'w9', 'status' => TaxForm::APPROVED])->count(),
                'w8Approved' => TaxForm::query()->where(['form' => 'w8ben', 'status' => TaxForm::APPROVED])->count(),
                'waiting' => TaxForm::query()->where('status', TaxForm::SUBMITTED)->count(),
            ],
            'nec' => [
                'threshold' => $threshold,
                'rows' => array_slice($rows, 0, 200),
                'count' => count($rows),
                'reportable' => count(array_filter($rows, fn (array $r): bool => $r['reportable'])),
                'issues' => count(array_filter($rows, fn (array $r): bool => $r['issue'] !== null)),
                'dueNote' => 'Recipient copies and the IRS filing for '.$year.' are due January 31, '.($year + 1).'.',
            ],
            'canExport' => Gate::allows('tax.export'),
        ]);
    }

    public function threshold(Request $request, NecReport $nec): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2026', 'max:2100'],
            'amount' => ['required', 'regex:/^\d{3,6}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ]);

        try {
            $nec->setThreshold((int) $data['year'], Money::of((string) $data['amount'])->cents, (string) $data['reason'], $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return back()->with('status', 'Threshold saved.');
    }

    public function export(Request $request, NecReport $nec, StepUpCode $stepUp): StreamedResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'min:2026', 'max:2100'], 'code' => ['required', 'string', 'max:12']]);
        $user = $this->user($request);
        $stepUp->verify($user, (string) $data['code']);
        $rows = $nec->exportRows((int) $data['year'], $user);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker so Excel shows names and accents correctly
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "cng-1099-nec-{$data['year']}.csv", ['Content-Type' => 'text/csv', 'Cache-Control' => 'no-store, private']);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
