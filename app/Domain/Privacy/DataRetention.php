<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use App\Support\Audit\AuditLogger;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Nightly clean-up of personal data past its keeping period (config/cng-retention.php).
 * Records the law requires are only touched once their period is set; financial records,
 * the commission ledger, consent proofs and the audit log are never deleted here.
 */
final class DataRetention
{
    public const LABELS = [
        'privacy_exports' => 'Expired data downloads',
        'sessions' => 'Signed-in session records',
        'devices' => 'Remembered devices',
        'abandoned_joins' => 'Unfinished sign-ups',
        'failed_jobs' => 'Failed background jobs',
        'kyc_images' => 'ID images after review',
        'replaced_tax_numbers' => 'Tax numbers on replaced forms',
        'closed_ticket_text' => 'Wording of closed support tickets',
        'retail_customer_names' => 'Customer names in retail logs',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, int|null> days per data class; null = kept (not set) */
    public function policy(): array
    {
        $out = ['privacy_exports' => 0];

        foreach (array_keys(self::LABELS) as $key) {
            if ($key === 'privacy_exports') {
                continue;
            }

            $days = config("cng-retention.{$key}");
            $out[$key] = $days === null || $days === '' ? null : max(1, (int) $days);
        }

        return $out;
    }

    /** @return array<string, int> how many records were (or, on a dry run, would be) cleaned per class */
    public function run(bool $dryRun = false): array
    {
        $policy = $this->policy();
        $done = [];

        $done['privacy_exports'] = $this->apply(
            DB::table('privacy_requests')->whereNotNull('file_path')->where('file_expires_at', '<', now()),
            $dryRun,
            function ($rows): void {
                foreach ($rows as $r) {
                    Storage::disk('local')->delete((string) data_get($r, 'file_path'));
                }
                DB::table('privacy_requests')->whereIn('id', $rows->pluck('id'))->update(['file_path' => null]);
            },
        );

        if (($d = $policy['sessions']) !== null) {
            $done['sessions'] = $this->apply(DB::table('user_sessions')->where('last_seen_at', '<', now()->subDays($d)), $dryRun,
                fn ($rows) => DB::table('user_sessions')->whereIn('id', $rows->pluck('id'))->delete());
        }

        if (($d = $policy['devices']) !== null) {
            $done['devices'] = $this->apply(DB::table('known_devices')->where('last_seen_at', '<', now()->subDays($d)), $dryRun,
                fn ($rows) => DB::table('known_devices')->whereIn('id', $rows->pluck('id'))->delete());
        }

        if (($d = $policy['abandoned_joins']) !== null) {
            $done['abandoned_joins'] = $this->apply(DB::table('enrollment_drafts')->whereNull('member_id')->where('expires_at', '<', now()->subDays($d)), $dryRun,
                fn ($rows) => DB::table('enrollment_drafts')->whereIn('id', $rows->pluck('id'))->delete());
        }

        if (($d = $policy['failed_jobs']) !== null) {
            $done['failed_jobs'] = $this->apply(DB::table('failed_jobs')->where('failed_at', '<', now()->subDays($d)), $dryRun,
                fn ($rows) => DB::table('failed_jobs')->whereIn('id', $rows->pluck('id'))->delete());
        }

        if (($d = $policy['kyc_images']) !== null) {
            $done['kyc_images'] = $this->apply(
                DB::table('kyc_checks')->whereIn('status', ['approved', 'rejected'])->whereNotNull('reviewed_at')->where('reviewed_at', '<', now()->subDays($d))->where('front_path', '!=', 'removed'),
                $dryRun,
                function ($rows): void {
                    foreach ($rows as $r) {
                        Storage::disk('local')->delete(array_values(array_filter([(string) data_get($r, 'front_path'), (string) data_get($r, 'back_path')])));
                    }
                    DB::table('kyc_checks')->whereIn('id', $rows->pluck('id'))->update(['front_path' => 'removed', 'back_path' => null]);
                },
            );
        }

        if (($d = $policy['replaced_tax_numbers']) !== null) {
            $done['replaced_tax_numbers'] = $this->apply(DB::table('tax_forms')->where('status', 'replaced')->whereNotNull('tin')->where('updated_at', '<', now()->subDays($d)), $dryRun,
                fn ($rows) => DB::table('tax_forms')->whereIn('id', $rows->pluck('id'))->update(['tin' => null]));
        }

        if (($d = $policy['closed_ticket_text']) !== null) {
            $done['closed_ticket_text'] = $this->apply(
                DB::table('support_tickets')->whereIn('status', ['solved', 'closed'])->where('updated_at', '<', now()->subDays($d))->where('body', '!=', 'Removed after the keeping period.'),
                $dryRun,
                fn ($rows) => DB::table('support_tickets')->whereIn('id', $rows->pluck('id'))->update(['body' => 'Removed after the keeping period.']),
            );
        }

        if (($d = $policy['retail_customer_names']) !== null) {
            $done['retail_customer_names'] = $this->apply(
                DB::table('retail_sales')->where('sold_on', '<', now()->subDays($d)->toDateString())->where('customer_name', '!=', 'Removed'),
                $dryRun,
                fn ($rows) => DB::table('retail_sales')->whereIn('id', $rows->pluck('id'))->update(['customer_name' => 'Removed', 'customer_email' => null]),
            );
        }

        if (! $dryRun) {
            Cache::forever('retention.last_run', ['at' => now()->toIso8601String(), 'counts' => $done]);

            if (array_sum($done) > 0) {
                $this->audit->record('privacy.retention_applied', 'platform', null, array_filter($done));
            }
        }

        return $done;
    }

    /**
     * Counts the matching rows, and cleans them in batches unless this is a dry run.
     *
     * @param  Builder  $query
     * @param  callable(Collection<int, \stdClass>): mixed  $clean
     */
    private function apply($query, bool $dryRun, callable $clean): int
    {
        if ($dryRun) {
            return (clone $query)->count();
        }

        $count = 0;

        (clone $query)->orderBy('id')->chunkById(500, function ($rows) use ($clean, &$count): void {
            $clean($rows);
            $count += $rows->count();
        });

        return $count;
    }
}
