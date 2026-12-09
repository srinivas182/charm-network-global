<?php

use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;

afterEach(fn () => CarbonImmutable::setTestNow());

it('reports business dates in the platform time zone', function () {
    $clock = new PlatformClock('America/New_York');

    // 02:30 UTC on 10 Dec is still 9 Dec in New York.
    expect($clock->businessDate(CarbonImmutable::parse('2026-12-10 02:30:00', 'UTC')))->toBe('2026-12-09');
});

it('releases a held credit 13 calendar days later at the same local time', function () {
    $clock = new PlatformClock('America/New_York');
    $purchase = CarbonImmutable::parse('2026-12-09 14:02:11', 'America/New_York');

    expect($clock->releaseAt($purchase, 13)->toDateTimeString())->toBe('2026-12-22 14:02:11');
});

it('keeps the local time across a daylight-saving change', function () {
    $clock = new PlatformClock('America/New_York');
    $purchase = CarbonImmutable::parse('2027-03-01 10:00:00', 'America/New_York'); // DST starts 14 Mar 2027

    expect($clock->releaseAt($purchase, 13)->format('Y-m-d H:i'))->toBe('2027-03-14 10:00');
});

it('uses the controllable test clock', function () {
    CarbonImmutable::setTestNow('2026-12-09 12:00:00');

    expect((new PlatformClock('UTC'))->today()->toDateTimeString())->toBe('2026-12-09 00:00:00');
});
