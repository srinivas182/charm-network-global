<?php

/*
| Scale proof (QA-24 preparation). Not part of the normal suite:
|   composer perf                       (SQLite, 100,000 members)
|   nightly CI runs it on MySQL 8.4.
| Targets from checklist 8.6: 5-level upline and level counts under 200 ms at 100,000+ members.
*/

use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use Illuminate\Support\Facades\Artisan;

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
