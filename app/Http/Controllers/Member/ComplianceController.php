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
            'country' => ['required', 'string', 'size:2', $w9 ? Rule::in(['US']) : Rule::notIn(['US'])],
            'address.line1' => ['required', 'string', 'max:120'],
            'address.city' => ['required', 'string', 'max:80'],
            'address.region' => ['nullable', 'string', 'max:40'],
            'address.postal_code' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => [$w9 ? 'nullable' : 'required', 'date', 'before:-18 years'],
            'signed_name' => ['required', 'string', 'max:120'],
            'certify' => ['accepted'],
        ], [
            'tin.regex' => 'Enter a 9-digit SSN (123-45-6789) or EIN (12-3456789).',
            'country.in' => 'A W-9 is for US persons. Choose W-8BEN if you are not a US person.',
            'country.not_in' => 'US persons complete a W-9.',
            'certify.accepted' => 'Please confirm the certification to sign.',
        ]);

        $compliance->submitTaxForm($this->member($request), $data, $request->ip());

        return back()->with('status', 'Thank you. Your tax form is with our compliance team for review.');
    }

    public function storeKyc(Request $request, Compliance $compliance): RedirectResponse
    {
        $data = $request->validate([
            'document_type' => ['required', Rule::in(['drivers_license', 'passport', 'id_card'])],
            'front' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:10240'],
            'back' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:10240'],
        ]);

        $front = $request->file('front');
        abort_if($front === null || is_array($front), 422);
        $back = $request->file('back');

        $compliance->submitKyc($this->member($request), (string) $data['document_type'], $front, $back instanceof UploadedFile ? $back : null);

        return back()->with('status', 'Thank you. Your ID is stored encrypted and only our compliance team can see it.');
    }
}
