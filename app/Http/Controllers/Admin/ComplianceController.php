<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Compliance\Compliance;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\Members\Member;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * A11 · KYC and retail logs: review tax forms and ID documents (images decrypted only for
 * this screen, every view audited), and see who is below the 70% retail target.
 */
final class ComplianceController
{
    public function index(Compliance $compliance): Response
    {
        $members = Member::query()->with('user:id,name')->where('status', Member::STATUS_ACTIVE)->limit(500)->get();
        $retail = $members->map(fn (Member $m): array => ['memberId' => $m->id, 'name' => $m->user->name] + $compliance->retailMeter($m))
            ->filter(fn (array $r): bool => $r['personalCents'] + $r['retailCents'] > 0)->sortBy('percent')->values()->all();
        $month = now()->format('Y-m');

        // Sprint 25c · Honesty Receipts this month, per member: verified / awaiting / disputed / unconfirmed.
        $receipts = DB::table('retail_sales')->whereNotNull('certified_at')->where('sold_on', 'like', $month.'%')
            ->selectRaw('member_id, receipt_status, count(*) as n')->groupBy('member_id', 'receipt_status')->get()->groupBy('member_id');
        $retail = array_map(function (array $r) use ($receipts): array {
            $rows = $receipts->get($r['memberId'], collect());

            return $r + ['receipts' => [
                'verified' => (int) $rows->where('receipt_status', 'verified')->sum('n'), 'awaiting' => (int) $rows->where('receipt_status', 'awaiting')->sum('n'),
                'disputed' => (int) $rows->where('receipt_status', 'disputed')->sum('n'), 'unconfirmed' => (int) $rows->where('receipt_status', 'unconfirmed')->sum('n'),
            ]];
        }, $retail);
        $withoutReceipt = $members->filter(fn (Member $m): bool => ! $receipts->has($m->id))->count();

        return Inertia::render('admin/kyc', [
            'taxForms' => TaxForm::query()->with('member.user:id,name')->where('status', TaxForm::SUBMITTED)->oldest()->limit(50)->get()->map(fn (TaxForm $f): array => [
                'id' => $f->id,
                'member' => ['id' => $f->member_id, 'name' => $f->member->user->name],
                'form' => $f->form,
                'legalName' => $f->legal_name,
                'businessName' => $f->business_name,
                'classification' => $f->tax_classification,
                'tin' => $f->tin_last4 === null ? 'none' : strtoupper($f->tin_type).' •••'.$f->tin_last4,
                'country' => $f->country,
                'address' => $f->address,
                'signedName' => $f->signed_name,
                'signedAt' => $f->signed_at->toIso8601String(),
            ])->all(),
            'kyc' => KycCheck::query()->with('member.user:id,name')->where('status', 'submitted')->oldest()->limit(50)->get()->map(fn (KycCheck $k): array => [
                'id' => $k->id,
                'member' => ['id' => $k->member_id, 'name' => $k->member->user->name],
                'document' => $k->document_type,
                'hasBack' => $k->back_path !== null,
                'at' => $k->created_at?->toIso8601String(),
            ])->all(),
            'retail' => $retail,
            'attestedThisMonth' => DB::table('compliance_attestations')->where('month', $month)->count(),
            'activeMembers' => $members->count(),
            'withoutReceipt' => max(0, $withoutReceipt),
        ]);
    }

    public function review(Request $request, string $kind, int $id, Compliance $compliance): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:500']]);
        $item = $kind === 'tax' ? TaxForm::query()->findOrFail($id) : KycCheck::query()->findOrFail($id);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $compliance->review($item, (bool) $data['approve'], $data['note'] ?? null, $user);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['note' => $e->getMessage()]);
        }

        return back()->with('status', $data['approve'] ? 'Approved.' : 'Sent back to the member with your note.');
    }

    public function image(Request $request, KycCheck $check, string $side, Compliance $compliance, AuditLogger $audit): HttpResponse
    {
        abort_unless(in_array($side, ['front', 'back'], true), 404);
        $image = $compliance->kycImage($check, $side);
        $audit->record('compliance.kyc_viewed', $check->member, null, ['check' => $check->id, 'side' => $side], $request->user() instanceof User ? $request->user() : null);

        return response($image['data'], 200, [
            'Content-Type' => in_array($image['mime'], ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true) ? $image['mime'] : 'application/octet-stream',
            'Cache-Control' => 'no-store, private',
            'Content-Disposition' => 'inline',
        ]);
    }
}
