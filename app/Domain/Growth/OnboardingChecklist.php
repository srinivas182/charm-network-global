<?php

declare(strict_types=1);

namespace App\Domain\Growth;

use App\Domain\Commerce\Subscription;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Domain\Payouts\PayoutService;
use Illuminate\Support\Facades\DB;

/** The "what to do next" list on the dashboard: each step with its state and where to do it. */
final class OnboardingChecklist
{
    public function __construct(private readonly PayoutService $payouts, private readonly CompPlanRepository $plans) {}

    /** @return list<array{key: string, label: string, hint: string, done: bool, waiting: bool, href: string}> */
    public function for(Member $member): array
    {
        $member->loadMissing(['user', 'subscription']);
        $form = TaxForm::query()->where('member_id', $member->id)->where('status', '!=', TaxForm::REPLACED)->latest('id')->first();
        $kyc = KycCheck::query()->where('member_id', $member->id)->latest('id')->first();
        $kycRequired = $this->plans->current()->rule('kyc_required_for_payout') === true;
        $shared = DB::table('link_visits')->where('member_id', $member->id)->exists() || DB::table('members')->where('sponsor_id', $member->id)->exists();

        $steps = [
            ['key' => 'phone', 'label' => 'Verify your mobile', 'hint' => 'Sign-in codes and important alerts go here.', 'done' => $member->user->phone_verified_at !== null, 'waiting' => false, 'href' => '/settings/profile'],
            ['key' => 'books', 'label' => 'Get your first Books Package', 'hint' => 'This makes you active and starts your 30-day cycle.', 'done' => $member->activated_at !== null, 'waiting' => false, 'href' => '/books'],
            ['key' => 'autoship', 'label' => 'Turn on Books auto-ship', 'hint' => 'Stay active every cycle without thinking about it, and unlock clothing earnings.', 'done' => $member->subscription !== null && $member->subscription->status !== Subscription::CANCELLED, 'waiting' => false, 'href' => '/books'],
            ['key' => 'share', 'label' => 'Share your personal link', 'hint' => 'Send it to the first three people you think of.', 'done' => $shared, 'waiting' => false, 'href' => '/share'],
            ['key' => 'tax', 'label' => 'Submit your tax form', 'hint' => 'A W-9 (US) or W-8BEN is needed before any payout.', 'done' => $form?->status === TaxForm::APPROVED, 'waiting' => $form?->status === TaxForm::SUBMITTED, 'href' => '/kyc-tax'],
        ];

        if ($kycRequired) {
            $steps[] = ['key' => 'kyc', 'label' => 'Upload your ID', 'hint' => 'A one-time identity check before payouts.', 'done' => $kyc?->status === 'approved', 'waiting' => $kyc?->status === 'submitted', 'href' => '/kyc-tax'];
        }

        $steps[] = ['key' => 'payout', 'label' => 'Link your payout account', 'hint' => 'Where your commissions are paid.', 'done' => $this->payouts->account($member) !== null, 'waiting' => false, 'href' => '/wallet'];

        return $steps;
    }
}
