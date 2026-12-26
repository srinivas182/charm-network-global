<?php

use App\Domain\Dashboard\AdminDashboardStats;
use App\Domain\Dashboard\Buckets;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 27 · visual dashboards: six-month trends for distributors and range-based charts and
 * KPIs for the Super Admin overview.
 */

beforeEach(fn () => installPlatform());

it('gives distributors six months of earnings and team growth', function () {
    [$sponsor, $buyer] = sponsorLine(2);

    $this->actingAs($sponsor->user)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('trends.months', 6)
        ->where('trends.books.5', 13333)
        ->where('trends.thisMonthCents', 13333)
        ->where('trends.lastMonthCents', 0)
        ->where('trends.teamJoins.5', 1)
        ->where('trends.teamSize.5', 1)
        ->where('trends.teamActive', 1));
});

it('counts earlier team members in the starting team size', function () {
    [$sponsor, $buyer] = sponsorLine(2);
    DB::table('members')->where('id', $buyer->id)->update(['joined_at' => now()->subYear()]);

    $this->actingAs($sponsor->user)->get('/dashboard')->assertInertia(fn (Assert $p) => $p
        ->where('trends.teamJoins', [0, 0, 0, 0, 0, 0])
        ->where('trends.teamSize', [1, 1, 1, 1, 1, 1]));
});

it('shows Super Admin revenue, members, commissions and leaders for the chosen range', function () {
    [$sponsor, $buyer] = sponsorLine(2);
    wearOrder($buyer, '650.00');

    $this->actingAs(owner())->get('/admin?range=7d')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('admin/overview')
        ->where('stats.range', '7d')
        ->has('stats.labels', 7)
        ->where('stats.totals.clothingCents', 65000)
        ->where('stats.totals.revenueCents', fn ($v) => $v > 65000)
        ->where('stats.totals.joins', fn ($v) => $v >= 2)
        ->where('stats.topEarners.0.id', $sponsor->id)
        ->has('stats.topRecruiters')
        ->where('commissions.heldCents', fn ($v) => $v > 0));
});

it('falls back to 30 days and sizes every range correctly', function () {
    $stats = app(AdminDashboardStats::class);

    expect($stats->for('nonsense')['range'])->toBe('30d')
        ->and($stats->for('30d')['labels'])->toHaveCount(30)
        ->and($stats->for('today')['labels'])->toHaveCount(24)
        ->and($stats->for('90d')['labels'])->toHaveCount(90)
        ->and($stats->for('12m')['labels'])->toHaveCount(12);
});

it('compares with the period before', function () {
    [$sponsor, $buyer] = sponsorLine(2);
    wearOrder($buyer, '650.00');
    $this->travel(9)->days();

    $stats = app(AdminDashboardStats::class)->for('7d');
    expect($stats['totals']['clothingCents'])->toBe(0)
        ->and($stats['previous']['revenueCents'])->toBeGreaterThanOrEqual(65000);
});

it('groups by business day in the platform zone, not UTC', function () {
    $member = makeMember();
    // 03:00 UTC on 27 Dec is 22:00 on 26 Dec in New York.
    DB::table('members')->where('id', $member->id)->update(['joined_at' => '2026-12-27 03:00:00']);
    $this->travelTo(CarbonImmutable::parse('2026-12-27 15:00:00', 'UTC'));

    $clock = app(PlatformClock::class);
    $buckets = (new Buckets($clock, $clock->today()->subDay(), 2, 'day'))->fill(DB::table('members')->where('id', $member->id), 'joined_at');

    expect($buckets->keys())->toBe(['2026-12-26', '2026-12-27'])->and($buckets->values())->toBe([1, 0]);
});

it('counts support tickets waiting in Needs attention', function () {
    $this->actingAs(makeMember()->user)->post('/support', ['category' => 'orders', 'subject' => 'Help', 'body' => 'Where is my order please?']);

    $this->actingAs(owner())->get('/admin')->assertInertia(fn (Assert $p) => $p->where('attention.supportWaiting', 1));
});
