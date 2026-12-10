<?php

/*
| Scale proof for the Income Disclosure Statement (Sprint 15). Not part of the normal suite:
|   composer perf
| Target: 10,000 members over five years (100,000 ledger lines, 50,000 orders) built in under 10 seconds.
*/

use App\Domain\Disclosure\DisclosureBuilder;
use App\Domain\Members\Member;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('builds a five-year statement for 10,000 members in under 10 seconds', function () {
    installPlatform();
    Artisan::call('cng:seed-network', ['--members' => (int) env('PERF_MEMBERS', 10000)]);
    $members = Member::query()->whereNotNull('sponsor_id')->pluck('id')->all();
    DB::table('members')->whereIn('id', $members)->update(['activated_at' => now()->subYears(5)]);

    $start = now()->subYears(5);
    $entries = [];
    $orders = [];
    $cycles = [];
    foreach ($members as $n => $id) {
        for ($k = 0; $k < 10; $k++) {
            $at = $start->copy()->addDays(($n * 7 + $k * 173) % 1800)->toDateTimeString();
            $entries[] = ['member_id' => $id, 'kind' => 'books', 'rule_code' => 'books.level', 'rule_detail' => 'perf', 'gross_cents' => 1000 + $k, 'net_cents' => 1000 + $k,
                'plan_version' => 'v1', 'earned_at' => $at, 'release_at' => $at, 'created_at' => $at];
            if ($k < 5) {
                $orders[] = ['reference' => 'CNG-P-'.$id.'-'.$k, 'idempotency_key' => (string) Str::uuid(), 'member_id' => $id, 'source' => 'autoship', 'status' => 'paid',
                    'total_cents' => 21999, 'paid_at' => $at, 'created_at' => $at, 'updated_at' => $at];
            }
        }
        $cycles[] = ['member_id' => $id, 'number' => 1, 'starts_on' => $start->toDateString(), 'ends_on' => $start->copy()->addDays(30)->toDateString(),
            'clothing_cents' => 0, 'cp_rank' => ($n % 14) ?: null, 'created_at' => now(), 'updated_at' => now()];
        if (count($entries) >= 5000) {
            DB::table('commission_entries')->insert($entries);
            DB::table('orders')->insert($orders);
            DB::table('member_cycles')->insert($cycles);
            [$entries, $orders, $cycles] = [[], [], []];
        }
    }
    DB::table('commission_entries')->insert($entries);
    DB::table('orders')->insert($orders);
    DB::table('member_cycles')->insert($cycles);

    $t = microtime(true);
    $f = app(DisclosureBuilder::class)->build($start->toDateString(), now()->toDateString(), true);
    $seconds = microtime(true) - $t;
    fwrite(STDERR, sprintf("\nIncome disclosure: %d members built in %.2f s\n", $f['population'], $seconds));

    expect($f['population'])->toBe(count($members))->and($seconds)->toBeLessThan(10.0);
})->group('performance');
