<?php

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\ReleaseCalendar;
use App\Domain\Commissions\RetailBonusTracker;
use App\Domain\Shopify\ShopifyOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 29d · The 14-day release calendar (D8) and the monthly retail bonus tracker (D7).
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 15:00', 'America/New_York'));
});

function ledger(int $memberId, int $cents, string $releaseAt, string $rule = 'books.level', string $kind = CommissionEntry::BOOKS, ?int $sourceId = null, ?string $earnedAt = null): void
{
    CommissionEntry::query()->create([
        'member_id' => $memberId, 'kind' => $kind, 'source_type' => $sourceId === null ? 'order' : 'shopify_order', 'source_id' => $sourceId ?? random_int(1, 99999),
        'source_ref' => 'REF-'.random_int(100, 999), 'rule_code' => $rule, 'rule_detail' => 'test', 'gross_cents' => $cents, 'net_cents' => $cents,
        'plan_version' => 'v30', 'earned_at' => ($earnedAt === null ? CarbonImmutable::parse($releaseAt, 'America/New_York')->subDays(13) : CarbonImmutable::parse($earnedAt, 'America/New_York'))->utc(),
        'release_at' => CarbonImmutable::parse($releaseAt, 'America/New_York')->utc(),
    ]);
}

it('lays out the next 14 days with what releases each day and the running withdrawable total', function () {
    $member = activeMember();
    ledger($member->id, 5000, '2027-01-01 12:00');          // already released: withdrawable now
    ledger($member->id, 13333, '2027-01-12 09:00');
    ledger($member->id, 1333, '2027-01-12 18:00');
    ledger($member->id, -2000, '2027-01-15 09:00');
    ledger($member->id, 9999, '2027-01-24 09:00');          // day 15: outside the window

    $calendar = app(ReleaseCalendar::class)->for($member);

    expect($calendar['availableCents'])->toBe(5000)
        ->and($calendar['days'])->toHaveCount(14)
        ->and($calendar['days'][0]['day'])->toBe('2027-01-10')
        ->and($calendar['days'][2])->toMatchArray(['day' => '2027-01-12', 'cents' => 14666, 'runningCents' => 19666])
        ->and($calendar['days'][2]['lines'])->toHaveCount(2)
        ->and($calendar['days'][5])->toMatchArray(['day' => '2027-01-15', 'cents' => -2000, 'runningCents' => 17666])
        ->and($calendar['days'][5]['lines'][0]['label'])->toBe('Reversal (refund or cancellation)')
        ->and($calendar['days'][13]['runningCents'])->toBe(17666)
        ->and($calendar['totalCents'])->toBe(12666);

    $this->actingAs($member->user)->get('/wallet')->assertInertia(fn (Assert $p) => $p->has('calendar.days', 14)->where('calendar.totalCents', 12666)->etc());
});

it('tracks customer sales through the member\'s link and the month-end retail bonus, month by month', function () {
    $member = activeMember();
    $order = fn (int $id, int $cents, string $at, string $status = ShopifyOrder::PAID, string $attribution = ShopifyOrder::BY_CART_REF) => ShopifyOrder::query()->create([
        'shopify_order_id' => $id, 'name' => "#{$id}", 'credited_member_id' => $member->id, 'attribution' => $attribution,
        'volume_cents' => $cents, 'status' => $status, 'ordered_at' => CarbonImmutable::parse($at, 'America/New_York')->utc(),
    ]);

    $dec = $order(9001, 20000, '2026-12-05 10:00');
    $jan = $order(9002, 15000, '2027-01-03 10:00');
    $order(9003, 8000, '2027-01-04 10:00', ShopifyOrder::CANCELLED);
    $order(9004, 50000, '2027-01-05 10:00', attribution: ShopifyOrder::BY_MEMBER_EMAIL); // the member's own order: not retail
    ledger($member->id, 2000, '2026-12-31 00:00', 'retail.bonus', CommissionEntry::CLOTHING, $dec->id, '2026-12-05 10:00');
    ledger($member->id, 1500, '2027-01-31 00:00', 'retail.bonus', CommissionEntry::CLOTHING, $jan->id, '2027-01-03 10:00');

    $tracker = app(RetailBonusTracker::class)->for($member);

    expect($tracker['months'])->toHaveCount(12)
        ->and($tracker['months'][0])->toMatchArray(['month' => '2027-01', 'orders' => 1, 'salesCents' => 15000, 'bonusCents' => 1500, 'releaseOn' => '2027-01-31', 'paid' => false])
        ->and($tracker['months'][1])->toMatchArray(['month' => '2026-12', 'orders' => 1, 'salesCents' => 20000, 'bonusCents' => 2000, 'releaseOn' => '2026-12-31', 'paid' => true])
        ->and($tracker['thisMonth']['orders'])->toHaveCount(2)
        ->and(collect($tracker['thisMonth']['orders'])->firstWhere('name', '#9002')['bonusCents'])->toBe(1500);

    $this->actingAs($member->user)->get('/shop')->assertInertia(fn (Assert $p) => $p->has('retailTracker.months', 12)->etc());
});
