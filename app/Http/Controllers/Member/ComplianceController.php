<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Compliance\Compliance;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\Payouts\Paymenture\PaymentureCompliance;
use App\Domain\Payouts\Paymenture\PaymentureKyc;
use App\Domain\Payouts\Paymenture\RefreshPaymentureKyc;
use App\Domain\Payouts\PayoutAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * D11 · KYC and tax forms. Payouts need an approved W-9 (US) or W-8BEN (non-US) and an
 * approved ID check. The TIN is encrypted; only its last four digits are ever shown.
 *
 * Sprint 29c · When Paymenture sends payouts, the identity check is Paymenture's hosted verification
 * and the tax form is completed in the Paymenture e-wallet; the platform no longer collects either.
 */
final class ComplianceController
{
    use CurrentMember;

    public function show(Request $request, PaymentureKyc $paymenture): Response
    {
        $member = $this->member($request);
        $form = TaxForm::query()->where('member_id', $member->id)->where('status', '!=', TaxForm::REPLACED)->latest('id')->first();
        $kyc = KycCheck::query()->where('member_id', $member->id)->latest('id')->first();

        return Inertia::render('kyc-tax', [
            'taxForm' => $form === null ? null : [
                'form' => $form->form,
                'status' => $form->status,
                'legalName' => $form->legal_name,
                'tin' => $form->tin_last4 === null ? null : '•••'.$form->tin_last4,
                'signedAt' => $form->signed_at->toIso8601String(),
                'note' => $form->review_note,
            ],
            'kyc' => $kyc === null ? null : ['status' => $kyc->status, 'document' => $kyc->document_type, 'at' => $kyc->created_at?->toIso8601String(), 'note' => $kyc->review_note],
            'name' => $member->user->name,
            'paymenture' => $paymenture->inUse() ? $this->paymenture($request, $paymenture) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function paymenture(Request $request, PaymentureKyc $paymenture): array
    {
        $member = $this->member($request);
        $record = PaymentureCompliance::query()->where('member_id', $member->id)->first();
        $returned = $request->query('kyc') === 'returned';

        // No webhook for this flow: read a pending check back when the member comes back or opens the page.
        if ($record !== null && $record->kyc_status === PaymentureCompliance::PENDING
            && ($returned || $record->kyc_checked_at === null || $record->kyc_checked_at->lessThan(now()->subMinutes(2)))) {
            RefreshPaymentureKyc::dispatch($member->id);
        }

        return [
            'ready' => $paymenture->ready(),
            'accountLinked' => PayoutAccount::query()->where(['member_id' => $member->id, 'provider' => 'paymenture'])->whereNull('replaced_at')->exists(),
            'kycStatus' => $record->kyc_status ?? PaymentureCompliance::NOT_STARTED,
            'kycStartedAt' => $record?->kyc_started_at?->toIso8601String(),
            'kycVerifiedAt' => $record?->kyc_verified_at?->toIso8601String(),
            'canStart' => in_array($record->kyc_status ?? PaymentureCompliance::NOT_STARTED, [...PaymentureCompliance::CAN_RETRY, PaymentureCompliance::PENDING], true),
            'checking' => $returned,
            'us' => strtoupper((string) ($member->country ?? 'US')) === 'US',
            'w9ConfirmedAt' => $record?->w9_confirmed_at?->toIso8601String(),
            'walletUrl' => route('member.paymenture-wallet'),
        ];
    }

    /** Sprint 29c · Opens Paymenture's hosted identity verification. */
    public function startPaymentureKyc(Request $request, PaymentureKyc $paymenture): HttpResponse
    {
        try {
            $url = $paymenture->start($this->member($request));
        } catch (InvalidArgumentException|\RuntimeException $e) {
            throw ValidationException::withMessages(['kyc' => $e instanceof InvalidArgumentException ? $e->getMessage() : __('Paymenture could not start the identity check. Please try again in a few minutes.')]);
        }

        return Inertia::location($url);
    }

    /** Sprint 29c · A US member confirms their W-9 is complete in the Paymenture e-wallet. */
    public function confirmPaymentureW9(Request $request, PaymentureKyc $paymenture): RedirectResponse
    {
        $data = $request->validate([
            'signed_name' => ['required', 'string', 'min:3', 'max:120'],
            'certify' => ['accepted'],
        ], ['certify.accepted' => __('Please check the box to confirm.')], ['signed_name' => __('signature (full name)')]);

        $paymenture->confirmW9($this->member($request), (string) $data['signed_name'], $request->ip());

        return back()->with('status', __('Thank you. Your W-9 confirmation is saved.'));
    }

    /** With Paymenture, tax forms and ID documents are no longer collected on the platform. */
    private function refuseWithPaymenture(string $field): void
    {
        if (app(PaymentureKyc::class)->inUse()) {
            throw ValidationException::withMessages([$field => __('This is now done with Paymenture: see the steps on this page.')]);
        }
    }

    public function storeTaxForm(Request $request, Compliance $compliance): RedirectResponse
    {
        $this->refuseWithPaymenture('form');
        $member = $this->member($request);
        $latest = TaxForm::query()->where('member_id', $member->id)->where('status', '!=', TaxForm::REPLACED)->latest('id')->first();
        if ($latest !== null && $latest->status === TaxForm::SUBMITTED) {
            throw ValidationException::withMessages(['form' => __('Your form is waiting for review. You can send a new one only if it is rejected.')]);
        }
        $w9 = $request->input('form') === 'w9';
        $data = $request->validate([
            'form' => ['required', Rule::in(['w9', 'w8ben'])],
            'legal_name' => ['required', 'string', 'max:120'],
            'business_name' => ['nullable', 'string', 'max:120'],
            'tax_classification' => [$w9 ? 'required' : 'nullable', Rule::in(['individual', 'sole_proprietor', 'llc', 'c_corp', 's_corp', 'partnership', 'trust'])],
            'tin_type' => ['required', Rule::in($w9 ? ['ssn', 'ein'] : ['foreign', 'none'])],
            'tin' => $w9
                ? ['required', 'regex:/^\d{3}-?\d{2}-?\d{4}$|^\d{2}-?\d{7}$/']
                : ['nullable', 'required_if:tin_type,foreign', 'string', 'max:30'],
            'country' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/', $w9 ? Rule::in(['US', 'us']) : Rule::notIn(['US', 'us'])],
            'address.line1' => ['required', 'string', 'max:120'],
            'address.city' => ['required', 'string', 'max:80'],
            'address.region' => ['nullable', 'string', 'max:40'],
            'address.postal_code' => $w9
                ? ['required', 'regex:/^\d{5}(-\d{4})?$/']
                : ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-]*$/'],
            'date_of_birth' => [$w9 ? 'nullable' : 'required', 'date', 'before:-18 years'],
            'signed_name' => ['required', 'string', 'max:120'],
            'certify' => ['accepted'],
        ], [
            'tin.regex' => 'Enter a 9-digit SSN (123-45-6789) or EIN (12-3456789).',
            'country.in' => 'A W-9 is for US persons. Choose W-8BEN if you are not a US person.',
            'country.not_in' => 'US persons complete a W-9.',
            'certify.accepted' => 'Please confirm the certification to sign.',
            'country.regex' => 'Enter the two-letter country code, letters only (for example CA or GB).',
            'address.postal_code.regex' => $w9 ? 'Enter a 5-digit ZIP code, for example 35209, or 35209-1234.' : 'Enter a valid postal code: letters, numbers, spaces, and hyphens only.',
        ], [
            // Plain names in messages instead of field keys like "address.line1" (test observation).
            'form' => __('form'), 'legal_name' => __('legal name'), 'business_name' => __('business name'), 'tax_classification' => __('tax classification'),
            'tin_type' => __('number type'), 'tin' => __('tax ID number'), 'country' => __('country'), 'address.line1' => __('street address'),
            'address.city' => __('city'), 'address.region' => __('region'), 'address.postal_code' => __('postal code'),
            'date_of_birth' => __('date of birth'), 'signed_name' => __('signature (full name)'),
        ]);
        $data['country'] = strtoupper((string) $data['country']);

        $compliance->submitTaxForm($member, $data, $request->ip());

        return back()->with('status', 'Thank you. Your tax form is with our compliance team for review.');
    }

    public function storeKyc(Request $request, Compliance $compliance): RedirectResponse
    {
        $this->refuseWithPaymenture('front');
        $latest = KycCheck::query()->where('member_id', $this->member($request)->id)->latest('id')->first();
        if ($latest !== null && in_array($latest->status, ['submitted', 'approved'], true)) {
            throw ValidationException::withMessages(['front' => $latest->status === 'approved'
                ? __('Your ID is approved. Nothing else is needed.')
                : __('Your ID is waiting for review. You can upload a new one only if it is rejected.')]);
        }
        $data = $request->validate([
            'document_type' => ['required', Rule::in(['drivers_license', 'passport', 'id_card'])],
            'front' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:10240'],
            'back' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:10240'],
        ], [], ['document_type' => __('document type'), 'front' => __('front of the ID'), 'back' => __('back of the ID')]);

        $front = $request->file('front');
        abort_if($front === null || is_array($front), 422);
        $back = $request->file('back');

        $compliance->submitKyc($this->member($request), (string) $data['document_type'], $front, $back instanceof UploadedFile ? $back : null);

        return back()->with('status', 'Thank you. Your ID is stored encrypted and only our compliance team can see it.');
    }
}
