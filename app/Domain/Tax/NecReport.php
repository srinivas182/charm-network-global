<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Compliance\TaxForm;
use App\Domain\Settings\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Year-end Form 1099-NEC data. "Paid" in a calendar year (platform time zone) is:
 *   payouts sent, less payouts that failed and came back, plus commissions used to pay the
 *   member's annual fee (money the member received and spent).
 * Which payments count is TO BE CONFIRMED by CNG's CPA; the rule sits in this one class.
 */
final class NecReport
{
    public const SETTING = 'nec_thresholds';

    /** IRS reporting thresholds by payment year, in cents. 2026: $2,000 (OBBBA). From 2027 indexed for inflation. */
    public const DEFAULT_THRESHOLDS = [2024 => 60000, 2025 => 60000, 2026 => 200000];

    public function __construct(private readonly PlatformClock $clock, private readonly AuditLogger $audit) {}

    /** @return array{cents: int, confirmed: bool} */
    public function threshold(int $year): array
    {
        $saved = $this->saved();

        if (array_key_exists((string) $year, $saved)) {
            return ['cents' => (int) $saved[(string) $year], 'confirmed' => true];
        }

        if (isset(self::DEFAULT_THRESHOLDS[$year])) {
            return ['cents' => self::DEFAULT_THRESHOLDS[$year], 'confirmed' => true];
        }

        // A later year the IRS has not indexed yet (or we have not recorded): use the latest known.
        return ['cents' => self::DEFAULT_THRESHOLDS[max(array_keys(self::DEFAULT_THRESHOLDS))], 'confirmed' => false];
    }

    public function setThreshold(int $year, int $cents, string $reason, User $actor): void
    {
        if ($cents < 60000 || $year < 2026) {
            throw new InvalidArgumentException('Enter the IRS threshold for 2026 or later ($600 minimum).');
        }

        $saved = $this->saved();
        $from = $this->threshold($year)['cents'];
        $saved[(string) $year] = $cents;
        PlatformSetting::query()->updateOrCreate(['key' => self::SETTING], ['value' => $saved, 'updated_by' => $actor->id]);
        $this->audit->record('tax.nec_threshold_set', 'platform', $reason, ['year' => $year, 'from' => $from, 'to' => $cents], $actor);
    }

    /**
     * Everyone paid in the year, largest first.
     *
     * @return list<array{memberId: int, name: string, paidCents: int, payoutCents: int, feeCents: int, form: string|null, formStatus: string|null, country: string|null, tinLast4: string|null, reportable: bool, issue: string|null, note: string|null}>
     */
    public function rows(int $year): array
    {
        [$start, $end] = $this->bounds($year);
        $threshold = $this->threshold($year)['cents'];

        $totals = DB::table('commission_entries')
            ->select('member_id')
            ->selectRaw('SUM(CASE WHEN kind IN (?, ?) THEN -net_cents ELSE 0 END) as payouts', [CommissionEntry::PAYOUT, CommissionEntry::PAYOUT_RETURN])
            ->selectRaw('SUM(CASE WHEN kind = ? THEN -net_cents ELSE 0 END) as fees', [CommissionEntry::FEE])
            ->whereIn('kind', [CommissionEntry::PAYOUT, CommissionEntry::PAYOUT_RETURN, CommissionEntry::FEE])
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('member_id')
            ->get();

        $ids = $totals->pluck('member_id')->all();
        $names = DB::table('members')->join('users', 'users.id', '=', 'members.user_id')->whereIn('members.id', $ids)->pluck('users.name', 'members.id');
        $forms = TaxForm::query()->whereIn('member_id', $ids)->where('status', '!=', TaxForm::REPLACED)->orderBy('id')->get()->keyBy('member_id');

        $rows = [];

        foreach ($totals as $t) {
            $paid = (int) $t->payouts + (int) $t->fees;

            if ($paid <= 0) {
                continue;
            }

            $form = $forms->get($t->member_id);
            $approvedW9 = $form !== null && $form->form === 'w9' && $form->status === TaxForm::APPROVED;
            $foreign = $form !== null && $form->form === 'w8ben' && $form->status === TaxForm::APPROVED;
            $over = $paid >= $threshold;

            $rows[] = [
                'memberId' => (int) $t->member_id,
                'name' => (string) ($names[$t->member_id] ?? '—'),
                'paidCents' => $paid,
                'payoutCents' => (int) $t->payouts,
                'feeCents' => (int) $t->fees,
                'form' => $form?->form,
                'formStatus' => $form?->status,
                'country' => $form?->country,
                'tinLast4' => $form?->tin_last4,
                'reportable' => $over && ! $foreign,
                'issue' => $over && ! $foreign && ! $approvedW9 ? 'Over the threshold without an approved W-9' : null,
                'note' => $over && $foreign ? 'W-8BEN on file: no 1099-NEC (ask the CPA about Form 1042-S)' : null,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['paidCents'] <=> $a['paidCents']);

        return $rows;
    }

    /**
     * CSV rows for a 1099 filing service (IRS IRIS, Track1099, Tax1099 …), with full tax numbers.
     * Only approved W-9s over the threshold. Every export is audited.
     *
     * @return list<list<string>>
     */
    public function exportRows(int $year, User $actor): array
    {
        $rows = array_values(array_filter($this->rows($year), fn (array $r): bool => $r['reportable'] && $r['form'] === 'w9' && $r['formStatus'] === TaxForm::APPROVED));
        $forms = TaxForm::query()->whereIn('member_id', array_column($rows, 'memberId'))->where('status', TaxForm::APPROVED)->get()->keyBy('member_id');

        $out = [['Tax year', 'Account number', 'Recipient TIN type', 'Recipient TIN', 'Recipient name', 'Business name', 'Address', 'City', 'State', 'ZIP', 'Country', 'Box 1 Nonemployee compensation']];

        foreach ($rows as $r) {
            $form = $forms->get($r['memberId']);

            if ($form === null) {
                continue;
            }

            $tin = (string) $form->tin;
            $out[] = [
                (string) $year,
                'CNG-'.$r['memberId'],
                strtoupper((string) $form->tin_type),
                $form->tin_type === 'ein' ? substr($tin, 0, 2).'-'.substr($tin, 2) : substr($tin, 0, 3).'-'.substr($tin, 3, 2).'-'.substr($tin, 5),
                $form->legal_name,
                (string) $form->business_name,
                (string) ($form->address['line1'] ?? ''),
                (string) ($form->address['city'] ?? ''),
                (string) ($form->address['region'] ?? ''),
                (string) ($form->address['postal_code'] ?? ''),
                $form->country,
                intdiv($r['paidCents'], 100).'.'.str_pad((string) ($r['paidCents'] % 100), 2, '0', STR_PAD_LEFT),
            ];
        }

        $this->audit->record('tax.nec_exported', 'platform', null, ['year' => $year, 'recipients' => count($out) - 1], $actor);

        return $out;
    }

    /** @return array<string, mixed> */
    private function saved(): array
    {
        $value = PlatformSetting::query()->find(self::SETTING)?->getAttribute('value');

        return is_array($value) ? $value : [];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} UTC bounds of the calendar year in the platform zone */
    private function bounds(int $year): array
    {
        $tz = $this->clock->timezone();

        return [
            CarbonImmutable::parse("{$year}-01-01 00:00:00", $tz)->utc(),
            CarbonImmutable::parse("{$year}-12-31 23:59:59", $tz)->utc(),
        ];
    }
}
