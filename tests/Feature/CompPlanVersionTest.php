<?php

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\CompPlan\CompPlanVersion;
use Carbon\CarbonImmutable;
use Database\Seeders\CompPlanSeeder;

beforeEach(fn () => $this->seed(CompPlanSeeder::class));

it('seeds plan v30 as the live plan, once', function () {
    $this->seed(CompPlanSeeder::class);

    expect(CompPlanVersion::query()->count())->toBe(1)
        ->and(CompPlanVersion::query()->live()->value('version'))->toBe('v30');
});

it('returns the plan in effect at a transaction time', function () {
    $plan = app(CompPlanRepository::class)->at(CarbonImmutable::parse('2026-12-09 12:00'));

    expect($plan->version)->toBe('v30')
        ->and($plan->booksAmountForLevel(1)->toDecimal())->toBe('133.33')
        ->and($plan->holdDays())->toBe(13);
});

it('uses a later version only for transactions after its effective date', function () {
    $settings = CompPlanVersion::query()->firstOrFail()->settings;
    $settings['payouts']['hold_days'] = 14;

    CompPlanVersion::create([
        'version' => 'v31', 'status' => CompPlanVersion::STATUS_LIVE,
        'effective_at' => CarbonImmutable::parse('2027-02-01'), 'settings' => $settings,
    ]);

    $repo = app(CompPlanRepository::class);

    expect($repo->at(CarbonImmutable::parse('2027-01-31 23:59'))->holdDays())->toBe(13)
        ->and($repo->at(CarbonImmutable::parse('2027-02-01 00:01'))->holdDays())->toBe(14);
});

it('refuses to edit a live version', function () {
    $live = CompPlanVersion::query()->firstOrFail();
    $settings = $live->settings;
    $settings['books']['level_cents'][0] = 20000;
    $live->settings = $settings;
    $live->save();
})->throws(LogicException::class, 'cannot be edited');

it('refuses invalid settings on save', function () {
    CompPlanVersion::create(['version' => 'bad', 'settings' => ['payable_levels' => 5]]);
})->throws(InvalidArgumentException::class);

it('refuses to delete a live version', function () {
    CompPlanVersion::query()->firstOrFail()->delete();
})->throws(LogicException::class);
