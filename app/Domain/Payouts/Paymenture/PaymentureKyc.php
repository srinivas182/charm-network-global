<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Paymenture;

use App\Domain\Compliance\KycCheck;
use App\Domain\Members\Member;
use App\Domain\Payouts\PaymentureProvider;
use App\Domain\Payouts\PayoutAccount;
use App\Domain\Payouts\PayoutProviders;
use App\Notifications\ComplianceReviewed;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Sprint 29c · Identity checks (KYC) and tax forms through Paymenture.
 *
 *  - Identity: the member opens Paymenture's hosted verification from D11. Paymenture has no webhook
 *    for this flow, so the platform reads the status back: when the member returns, hourly while a
 *    check is pending, and when D11 is opened. Once verified, any ID images the member had uploaded
 *    to the platform before are deleted (CNG decision, 29 Dec 2026: "delete once Paymenture KYC is live").
 *  - Tax forms: members complete the W-9 (US) or W-8BEN (non-US) in their Paymenture e-wallet, Tax tab.
 *    Paymenture has no API for the form's status and still accepts API payouts without it, so US members
 *    confirm on D11 that their W-9 is done before payouts are sent (safeguard approved 29 Dec 2026).
 */
final class PaymentureKyc
{
    public function __construct(
        private readonly PayoutProviders $providers,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Paymenture is the chosen payout provider and is connected, so identity checks and tax forms happen
     * there. Until it is connected, the platform's own forms (D11) are used.
     */
    public function inUse(): bool
    {
        return $this->providers->chosen() === 'paymenture' && $this->provider() !== null;
    }

    public function ready(): bool
    {
        return $this->provider() !== null;
    }

    /** Starts (or restarts) the hosted identity check; returns the address to send the member to. */
    public function start(Member $member): string
    {
        $record = PaymentureCompliance::for($member);

        if ($record->kyc_status === PaymentureCompliance::VERIFIED) {
            throw new InvalidArgumentException(__('Your identity is already verified. Nothing else is needed.'));
        }

        if ($record->kyc_status === 'blacklisted') {
            throw new InvalidArgumentException(__('Please contact CNG support about your identity check.'));
        }

        $provider = $this->provider() ?? throw new InvalidArgumentException(__('Identity checks are not available yet. Please try again later.'));
        $url = $provider->startKyc($this->account($member));

        $record->forceFill(['kyc_status' => PaymentureCompliance::PENDING, 'kyc_started_at' => now(), 'kyc_checked_at' => now()])->save();
        $this->audit->record('compliance.paymenture_kyc_started', $member, null, [], $member->user);

        return $url;
    }

    /** Reads the status back from Paymenture and acts on a change. */
    public function refresh(PaymentureCompliance $record): string
    {
        $member = $record->member()->with('user')->firstOrFail();
        $account = PayoutAccount::query()->where(['member_id' => $member->id, 'provider' => 'paymenture'])->whereNull('replaced_at')->latest('id')->first();
        $provider = $this->provider();

        if ($account === null || $provider === null) {
            return $record->kyc_status;
        }

        $status = $provider->kycStatus($account);
        $status = in_array($status, PaymentureCompliance::STATUSES, true) ? $status : PaymentureCompliance::PENDING;
        $before = $record->kyc_status;

        $record->forceFill(['kyc_status' => $status, 'kyc_checked_at' => now()])->save();

        if ($status === $before) {
            return $status;
        }

        $this->audit->record('compliance.paymenture_kyc_status', $member, null, ['from' => $before, 'to' => $status]);

        if ($status === PaymentureCompliance::VERIFIED) {
            $record->forceFill(['kyc_verified_at' => now()])->save();
            $this->deleteLocalIdDocuments($member);
            $member->user->notify(new ComplianceReviewed('kyc', true, ''));
        } elseif (in_array($status, ['rejected', 'expired', 'cancelled'], true)) {
            $member->user->notify(new ComplianceReviewed('kyc', false, __('Paymenture could not complete your identity check (:status). Start it again from KYC & tax forms.', ['status' => $status])));
        }

        return $status;
    }

    /** A US member confirms their W-9 is complete in the Paymenture e-wallet (Tax tab). */
    public function confirmW9(Member $member, string $signedName, ?string $ip): void
    {
        $record = PaymentureCompliance::for($member);
        $record->forceFill(['w9_confirmed_at' => now(), 'w9_confirmed_name' => mb_substr(trim($signedName), 0, 120), 'w9_confirmed_ip' => $ip])->save();
        $this->audit->record('compliance.paymenture_w9_confirmed', $member, null, [], $member->user);
    }

    /** ID images uploaded to the platform before Paymenture KYC: deleted once Paymenture has verified the member. */
    private function deleteLocalIdDocuments(Member $member): void
    {
        $checks = KycCheck::query()->where('member_id', $member->id)->get();

        if ($checks->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($checks, $member): void {
            foreach ($checks as $check) {
                Storage::disk('local')->delete(array_values(array_filter([$check->front_path, $check->back_path])));
                $check->delete();
            }

            $this->audit->record('compliance.kyc_local_deleted', $member, 'Verified by Paymenture; platform copies deleted', ['documents' => $checks->count()]);
        });
    }

    private function account(Member $member): PayoutAccount
    {
        return PayoutAccount::query()->where(['member_id' => $member->id, 'provider' => 'paymenture'])->whereNull('replaced_at')->latest('id')->first()
            ?? throw new InvalidArgumentException(__('First link your Paymenture payout account under Wallet & payouts, then start the identity check.'));
    }

    private function provider(): ?PaymentureProvider
    {
        $provider = $this->providers->real('paymenture');

        return $provider instanceof PaymentureProvider && $provider->isReady() ? $provider : null;
    }
}
