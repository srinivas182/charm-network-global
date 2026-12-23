<?php

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\CompPlan\CompPlanVersion;
use App\Domain\Settings\TimeZoneSetting;
use App\Support\Clock\PlatformClock;

beforeEach(fn () => installPlatform());

function rulesForm(array $overrides = []): array
{
    return array_merge([
        'forfeited_downline' => 'company',
        'books_unqualified_upline' => 'roll_up',
        'clothing_unqualified_upline' => 'company',
        'clothing_mid_cycle_method' => 'difference',
        'restart_purchase_pays' => false,
        'payout_minimum_cents' => 100,
        'kyc_required_for_payout' => true,
        'autoship_retry_days' => [2, 5],
        'autoship_reminder_days' => 3,
        'restart_reminder_days' => [14, 7, 3, 1],
        'clothing_requires_autoship' => true, 'retail_bonus_bps' => 0, 'retail_bonus_first_month_cutoff_day' => 10, 'retail_orders_pay_upline' => false,
        'shopify_manual_assign_days' => 14,
        'reason' => 'William confirmed Scenario D on the call',
    ], $overrides);
}

it('changes plan rules as a new version that starts later, leaving the current version untouched', function () {
    $this->actingAs(owner());
    $start = now()->addDays(3)->startOfDay();

    $this->put('/admin/comp-plan/rules', rulesForm(['code' => '000000']))->assertSessionHasErrors('code');
    $this->put('/admin/comp-plan/rules', rulesForm(['code' => smsCodeFor(owner()), 'effective_at' => $start->toIso8601String()]))->assertSessionHasNoErrors();

    $plans = app(CompPlanRepository::class);
    expect(CompPlanVersion::query()->count())->toBe(2)
        ->and(CompPlanVersion::query()->latest('id')->value('version'))->toBe('v30.1')
        ->and($plans->current()->rule('forfeited_downline'))->toBe('roll_up')
        ->and($plans->at($start->addMinute())->rule('forfeited_downline'))->toBe('company')
        ->and($plans->at($start->addMinute())->rule('clothing_unqualified_upline'))->toBe('company');
});

it('lets only the Owner change plan rules', function () {
    $this->actingAs(staff('finance'))->get('/admin/comp-plan')->assertOk();
    $this->put('/admin/comp-plan/rules', rulesForm(['code' => '123456']))->assertForbidden();
});

it('changes the time zone at once before the first order, and only from a future date after that', function () {
    $this->actingAs(owner());

    $this->put('/admin/comp-plan/timezone', ['zone' => 'America/Chicago', 'reason' => 'CNG works on Central time', 'code' => smsCodeFor(owner())])->assertSessionHasNoErrors();
    expect(app(TimeZoneSetting::class)->current())->toBe('America/Chicago');

    activeMember(); // the first paid order locks immediate changes
    $this->travel(2)->minutes();

    $this->put('/admin/comp-plan/timezone', ['zone' => 'America/New_York', 'reason' => 'Back to Eastern', 'code' => smsCodeFor(owner())])->assertSessionHasErrors('zone');

    $from = now()->addDays(5)->toDateString();
    $this->travel(2)->minutes();
    $this->put('/admin/comp-plan/timezone', ['zone' => 'America/New_York', 'from' => $from, 'reason' => 'Back to Eastern', 'code' => smsCodeFor(owner())])->assertSessionHasNoErrors();

    expect(app(TimeZoneSetting::class)->describe())->toMatchArray(['zone' => 'America/Chicago'])
        ->and(app(TimeZoneSetting::class)->describe()['next']['zone'])->toBe('America/New_York');

    $this->travel(6)->days();
    app()->forgetScopedInstances();
    expect(app(PlatformClock::class)->timezone())->toBe('America/New_York');
});
