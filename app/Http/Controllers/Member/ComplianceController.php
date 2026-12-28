<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Compliance\Compliance;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D11 · KYC and tax forms. Payouts need an approved W-9 (US) or W-8BEN (non-US) and an
 * approved ID check. The TIN is encrypted; only its last four digits are ever shown.
 */
final class ComplianceController
{
    use CurrentMember;

    public function show(Request $request): Response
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
        ]);
    }

    public function storeTaxForm(Request $request, Compliance $compliance): RedirectResponse
    {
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
