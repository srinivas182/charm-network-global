<?php

/*
| Scale proof (QA-24 preparation). Not part of the normal suite:
|   composer perf                       (SQLite, 100,000 members)
|   nightly CI runs it on MySQL 8.4.
| Targets from checklist 8.6: 5-level upline and level counts under 200 ms at 100,000+ members.
*/

use App\Domain\Commerce\Order;
use App\Domain\Commissions\CommissionEngine;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('finds uplines and level counts in under 200 ms with 100,000 members', function () {
    installPlatform();
    $members = (int) env('PERF_MEMBERS', 100000);
    Artisan::call('cng:seed-network', ['--members' => $members]);

    $repo = app(GenealogyRepository::class);
    $deepest = Member::query()->orderByDesc('id')->value('id');
    $samples = Member::query()->inRandomOrder()->limit(50)->pluck('id');

    $time = function (callable $fn): float {
        $start = hrtime(true);
        $fn();

        return (hrtime(true) - $start) / 1e6;
    };

    $uplineMs = $samples->map(fn ($id) => $time(fn () => $repo->uplines($id, 5)))->max();
    $levelsMs = $time(fn () => $repo->levelCounts(3333, 5));
    $childrenMs = $time(fn () => $repo->children(3333));

    fwrite(STDERR, sprintf("\n%d members · worst 5-level upline %.1f ms · root level counts %.1f ms · root children %.1f ms\n", $members, $uplineMs, $levelsMs, $childrenMs));

    expect(Member::query()->count())->toBe($members + 1)
        ->and($uplineMs)->toBeLessThan(200)
        ->and($levelsMs)->toBeLessThan(200)
        ->and($repo->uplines((int) $deepest, 5)->count())->toBeLessThanOrEqual(5);
})->group('performance');

it('posts a Books order\'s commissions in under 200 ms with 100,000 active members', function () {
    installPlatform();
    $members = (int) env('PERF_MEMBERS', 100000);
    Artisan::call('cng:seed-network', ['--members' => $members]);

    // Everyone active with an open cycle, so every walk pays five levels and deflation runs.
    $today = now()->toDateString();
    DB::table('members')->update(['status' => Member::STATUS_ACTIVE]);
    Member::query()->select('id')->chunkById(5000, function ($chunk) use ($today): void {
        DB::table('member_cycles')->insert($chunk->map(fn ($m) => [
            'member_id' => $m->id, 'number' => 1, 'starts_on' => $today, 'ends_on' => now()->addDays(30)->toDateString(),
            'clothing_cents' => 0, 'created_at' => now(), 'updated_at' => now(),
        ])->all());
    });

    $engine = app(CommissionEngine::class);
    $buyers = Member::query()->inRandomOrder()->limit(50)->pluck('id');
    $worst = 0.0;

    foreach ($buyers as $i => $buyerId) {
        $order = Order::create([
            'reference' => 'CNG-PERF'.$i, 'idempotency_key' => (string) Str::uuid(), 'member_id' => $buyerId,
            'source' => 'one_time', 'status' => 'paid', 'books_quantity' => 1, 'total_cents' => 21999, 'paid_at' => now(),
        ]);
        $start = hrtime(true);
        $engine->postBooks($order);
        $worst = max($worst, (hrtime(true) - $start) / 1e6);
    }

    fwrite(STDERR, sprintf("\n%d members · worst Books commission posting %.1f ms\n", $members, $worst));

    expect($worst)->toBeLessThan(200)
        ->and(CommissionEntry::query()->count())->toBeGreaterThan(0);
})->group('performance');
