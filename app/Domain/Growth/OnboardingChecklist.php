<?php

declare(strict_types=1);

namespace App\Domain\Growth;

use App\Domain\Academy\Academy;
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

        $academy = app(Academy::class);
        $steps = [
            ['key' => 'phone', 'label' => __('Verify your mobile'), 'hint' => __('Sign-in codes and important alerts go here.'), 'done' => $member->user->phone_verified_at !== null, 'waiting' => false, 'href' => '/settings/profile'],
            ['key' => 'books', 'label' => __('Get your first Books Package'), 'hint' => __('This makes you active and starts your 30-day cycle.'), 'done' => $member->activated_at !== null, 'waiting' => false, 'href' => '/books'],
            ['key' => 'autoship', 'label' => __('Turn on Books auto-ship'), 'hint' => __('Optional: places your Books purchase every cycle so you stay active without thinking about it.'), 'done' => $member->subscription !== null && $member->subscription->status !== Subscription::CANCELLED, 'waiting' => false, 'href' => '/books'],
            ['key' => 'academy', 'label' => __('Take the “First 7 days” course'), 'hint' => __('Short lessons on the products, how you earn, and sharing honestly.'), 'done' => $academy->completedPath($member, 'start'), 'waiting' => false, 'href' => '/academy'],
            ['key' => 'share', 'label' => __('Share your personal link'), 'hint' => __('Send it to the first three people you think of.'), 'done' => $shared, 'waiting' => false, 'href' => '/share'],
            ['key' => 'tax', 'label' => __('Submit your tax form'), 'hint' => __('A W-9 (US) or W-8BEN is needed before any payout.'), 'done' => $form?->status === TaxForm::APPROVED, 'waiting' => $form?->status === TaxForm::SUBMITTED, 'href' => '/kyc-tax'],
        ];

        if ($kycRequired) {
            $steps[] = ['key' => 'kyc', 'label' => __('Upload your ID'), 'hint' => __('A one-time identity check before payouts.'), 'done' => $kyc?->status === 'approved', 'waiting' => $kyc?->status === 'submitted', 'href' => '/kyc-tax'];
        }

        $steps[] = ['key' => 'payout', 'label' => __('Link your payout account'), 'hint' => __('Where your commissions are paid.'), 'done' => $this->payouts->account($member) !== null, 'waiting' => false, 'href' => '/wallet'];

        return $steps;
    }
}
