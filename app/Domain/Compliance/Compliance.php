<?php

declare(strict_types=1);

namespace App\Domain\Compliance;

use App\Domain\Commerce\Order;
use App\Domain\Members\Member;
use App\Domain\Shopify\ShopifyOrder;
use App\Jobs\ScanMemberRisk;
use App\Models\User;
use App\Notifications\ComplianceReviewed;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Compliance (M12): tax forms, KYC, the retail sales log and monthly attestations.
 */
final class Compliance
{
    public const RETAIL_TARGET_PERCENT = 70;

    public function __construct(private readonly AuditLogger $audit, private readonly PlatformClock $clock) {}

    /** @param array<string, mixed> $data validated form fields */
    public function submitTaxForm(Member $member, array $data, ?string $ip): TaxForm
    {
        return DB::transaction(function () use ($member, $data, $ip): TaxForm {
            TaxForm::query()->where('member_id', $member->id)->whereIn('status', [TaxForm::SUBMITTED, TaxForm::APPROVED])->update(['status' => TaxForm::REPLACED]);
            $tin = preg_replace('/[^0-9A-Za-z]/', '', (string) ($data['tin'] ?? '')) ?? '';

            $form = TaxForm::create([
                'member_id' => $member->id,
                'form' => $data['form'],
                'legal_name' => $data['legal_name'],
                'business_name' => $data['business_name'] ?? null,
                'tax_classification' => $data['tax_classification'] ?? null,
                'tin_type' => $data['tin_type'],
                'tin' => $tin === '' ? null : $tin,
                'tin_last4' => $tin === '' ? null : substr($tin, -4),
                'country' => strtoupper((string) $data['country']),
                'address' => $data['address'],
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'signed_name' => $data['signed_name'],
                'signed_at' => now(),
                'signed_ip' => $ip,
            ]);

            ScanMemberRisk::dispatch($member->id)->afterCommit(); // same tax number on another account?
            $this->audit->record('compliance.tax_form_submitted', $member, null, ['form' => $form->form, 'tin' => $form->tin_last4 === null ? null : '•••'.$form->tin_last4], $member->user);

            return $form;
        });
    }

    public function submitKyc(Member $member, string $documentType, UploadedFile $front, ?UploadedFile $back): KycCheck
    {
        $store = function (UploadedFile $file): string {
            $path = 'kyc/'.Str::uuid().'.bin';
            Storage::disk('local')->put($path, Crypt::encrypt(['mime' => $file->getMimeType(), 'data' => base64_encode((string) $file->get())]));

            return $path;
        };

        $check = KycCheck::create([
            'member_id' => $member->id,
            'status' => 'submitted',
            'document_type' => $documentType,
            'front_path' => $store($front),
            'back_path' => $back === null ? null : $store($back),
        ]);

        $this->audit->record('compliance.kyc_submitted', $member, null, ['document' => $documentType], $member->user);

        return $check;
    }

    /** @return array{mime: string, data: string} decrypted image for a reviewer */
    public function kycImage(KycCheck $check, string $side): array
    {
        $path = $side === 'back' ? $check->back_path : $check->front_path;

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            throw new InvalidArgumentException('Image not found.');
        }

        /** @var array{mime: string, data: string} $payload */
        $payload = Crypt::decrypt((string) Storage::disk('local')->get($path));

        return ['mime' => $payload['mime'], 'data' => (string) base64_decode($payload['data'], true)];
    }

    public function review(TaxForm|KycCheck $item, bool $approve, ?string $note, User $reviewer): void
    {
        if ($item->status !== 'submitted') {
            throw new InvalidArgumentException('Only submitted items can be reviewed.');
        }

        if (! $approve && ($note === null || trim($note) === '')) {
            throw new InvalidArgumentException('Say what the member needs to fix.');
        }

        $item->forceFill(['status' => $approve ? 'approved' : 'rejected', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note])->save();
        $this->audit->record($item instanceof TaxForm ? 'compliance.tax_form_reviewed' : 'compliance.kyc_reviewed', $item->member, $note, ['approved' => $approve], $reviewer);

        // Tell the member straight away (in-app, email and browser notification), not only on the D11 screen.
        $item->member->user->notify(new ComplianceReviewed($item instanceof TaxForm ? 'tax' : 'kyc', $approve, (string) $note));
    }

    /**
     * Retail share for a month: retail sales against retail plus the member's own purchases
     * (Books and clothing). The target is 70% retail.
     *
     * @return array{month: string, retailCents: int, personalCents: int, percent: int, target: int}
     */
    public function retailMeter(Member $member, ?string $month = null): array
    {
        $month ??= $this->clock->today()->format('Y-m');
        $start = CarbonImmutable::parse($month.'-01', $this->clock->timezone())->startOfMonth();
        $end = $start->endOfMonth();

        // Sales a customer said they did not make (Sprint 25c) do not count.
        $retail = (int) RetailSale::query()->where('member_id', $member->id)->whereBetween('sold_on', [$start->toDateString(), $end->toDateString()])
            ->where(fn ($q) => $q->whereNull('receipt_status')->orWhere('receipt_status', '!=', RetailSale::DISPUTED))->sum('amount_cents');
        $books = (int) Order::query()->where(['member_id' => $member->id, 'status' => Order::STATUS_PAID])->whereBetween('paid_at', [$start->utc(), $end->utc()])->sum('subtotal_cents');
        $clothing = (int) ShopifyOrder::query()->where(['buyer_member_id' => $member->id, 'status' => ShopifyOrder::PAID])->whereBetween('ordered_at', [$start->utc(), $end->utc()])->sum('volume_cents');
        $personal = $books + $clothing;
        $total = $retail + $personal;

        return [
            'month' => $month,
            'retailCents' => $retail,
            'personalCents' => $personal,
            'percent' => $total === 0 ? 0 : intdiv($retail * 100, $total),
            'target' => self::RETAIL_TARGET_PERCENT,
        ];
    }

    public function attest(Member $member, string $month, string $statement, ?string $ip): void
    {
        DB::table('compliance_attestations')->updateOrInsert(
            ['member_id' => $member->id, 'month' => $month],
            ['statement' => $statement, 'attested_at' => now(), 'ip' => $ip],
        );
        $this->audit->record('compliance.attested', $member, null, ['month' => $month], $member->user);
    }
}
