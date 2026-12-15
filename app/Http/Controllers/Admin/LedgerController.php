<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Commissions\CommissionEntry;
use App\Http\Presenters\CommissionEntryPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A6 · Commission ledger: every line, searchable, with totals and the rule that decided
 * it. Read-only by design; corrections are reversing entries (refunds, Week 4).
 */
final class LedgerController
{
    public const KINDS = ['books', 'clothing', 'skipped', 'reversal', 'fee'];

    public function index(Request $request): Response
    {
        $query = $this->filtered($request);
        $now = CarbonImmutable::now();

        $totals = (clone $query)->selectRaw('COUNT(*) as n, COALESCE(SUM(gross_cents), 0) as gross, COALESCE(SUM(net_cents), 0) as net')->first();

        return Inertia::render('admin/ledger', [
            'entries' => (clone $query)->with(['member.user:id,name', 'buyer.user:id,name'])->latest('id')->paginate(50)->withQueryString()
                ->through(fn (CommissionEntry $e): array => CommissionEntryPresenter::present($e, $now)),
            'filters' => $request->only(['member', 'ref', 'kind', 'from', 'to']),
            'totals' => ['count' => (int) ($totals->n ?? 0), 'grossCents' => (int) ($totals->gross ?? 0), 'netCents' => (int) ($totals->net ?? 0)],
        ]);
    }

    /** CSV of the filtered ledger, streamed so large exports never run out of memory. */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker so Excel shows names and accents correctly

            fputcsv($out, ['id', 'member_id', 'kind', 'source', 'source_ref', 'buyer_member_id', 'level', 'depth', 'bucket', 'rule_code', 'rule', 'gross', 'net', 'plan_version', 'earned_at_utc', 'release_at_utc', 'reverses_id']);

            $query->chunkById(1000, function ($rows) use ($out): void {
                foreach ($rows as $e) {
                    /** @var CommissionEntry $e */
                    fputcsv($out, [
                        $e->id, $e->member_id, $e->kind, $e->source_type, $e->source_ref, $e->buyer_member_id, $e->level, $e->depth, $e->bucket,
                        $e->rule_code, $e->rule_detail, self::decimal($e->gross_cents), self::decimal($e->net_cents), $e->plan_version,
                        $e->earned_at->utc()->format('Y-m-d H:i:s'), $e->release_at->utc()->format('Y-m-d H:i:s'), $e->reverses_id,
                    ]);
                }
            });

            fclose($out);
        }, 'cng-commission-ledger-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return Builder<CommissionEntry> */
    private function filtered(Request $request): Builder
    {
        $member = (string) $request->query('member', '');
        $ref = trim((string) $request->query('ref', ''));
        $kind = (string) $request->query('kind', '');
        $from = (string) $request->query('from', '');
        $to = (string) $request->query('to', '');

        return CommissionEntry::query()
            ->when(ctype_digit($member), fn ($q) => $q->where(fn ($w) => $w->where('member_id', (int) $member)->orWhere('buyer_member_id', (int) $member)))
            ->when($ref !== '', fn ($q) => $q->where('source_ref', $ref))
            ->when(in_array($kind, self::KINDS, true), fn ($q) => $q->where('kind', $kind))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1, fn ($q) => $q->where('earned_at', '>=', $from))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1, fn ($q) => $q->where('earned_at', '<', CarbonImmutable::parse($to)->addDay()));
    }

    /** Cents to "123.45" (negative-safe), for spreadsheets. */
    private static function decimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
