<?php

/*
| Scale proof for the comp plan simulator (Sprint 13). Not part of the normal suite:
|   composer perf
| Target: a month of 20,000 Books orders (about 100,000 ledger lines) simulated in under a minute.
*/

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\CompPlan\Simulation\DraftEditor;
use App\Domain\CompPlan\Simulation\PlanSimulation;
use App\Domain\CompPlan\Simulation\SimulationRunner;
use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

it('simulates a month of 20,000 orders in under a minute', function () {
    installPlatform();
    $orders = (int) env('PERF_ORDERS', 20000);
    Artisan::call('cng:seed-network', ['--members' => (int) env('PERF_MEMBERS', 20000)]);

    $today = now('America/New_York')->startOfDay();
    $members = Member::query()->where('status', Member::STATUS_ACTIVE)->where('id', '!=', 3333)->pluck('id')->all();
    $cycles = [];
    foreach (array_chunk($members, 1000) as $chunk) {
        DB::table('member_cycles')->insert(array_map(fn ($id) => ['member_id' => $id, 'number' => 1, 'starts_on' => $today->copy()->subDays(20)->toDateString(), 'ends_on' => $today->copy()->addDays(10)->toDateString(), 'clothing_cents' => 0, 'created_at' => now(), 'updated_at' => now()], $chunk));
    }
    $cycles = DB::table('member_cycles')->pluck('id', 'member_id')->all();

    $repo = app(GenealogyRepository::class);
    $rows = [];
    $plan = app(CompPlanRepository::class)->current();
    for ($i = 1; $i <= $orders; $i++) {
        $buyer = $members[array_rand($members)];
        $at = $today->copy()->subDays(random_int(0, 19))->addMinutes($i % 1440)->utc();
        $level = 1;
        foreach ($repo->uplines($buyer, 30) as $up) { // like the engine: walk on until five levels are paid
            if ($level > 5) {
                break;
            }
            if ($up->id === 3333) {
                break;
            }
            $active = $up->status === Member::STATUS_ACTIVE;
            $gross = $plan->booksAmountForLevel($level)->cents;
            $rows[] = [
                'member_id' => $up->id, 'kind' => $active ? 'books' : 'skipped', 'source_type' => 'books_order', 'source_id' => $i, 'source_ref' => 'PERF-'.$i,
                'buyer_member_id' => $buyer, 'level' => $level, 'depth' => (int) $up->getAttribute('depth'), 'bucket' => $level === 1 ? 'L1' : 'L2_5',
                'rule_code' => $active ? 'books.level'.$level : 'books.skipped.roll_up', 'rule_detail' => 'perf', 'gross_cents' => $active ? $gross : 0, 'net_cents' => $active ? $gross : 0,
                'member_cycle_id' => $active ? ($cycles[$up->id] ?? null) : null, 'plan_version' => $plan->version,
                'facts' => json_encode(['units' => 1, 'restart' => false, 'reason' => $active ? null : 'dormant', 'cycle_id' => $cycles[$up->id] ?? null]),
                'earned_at' => $at, 'release_at' => $at->copy()->addDays(13), 'created_at' => now(),
            ];
            if ($active) {
                $level++;
            }
        }
        if (count($rows) >= 2000) {
            DB::table('commission_entries')->insert($rows);
            $rows = [];
        }
    }
    DB::table('commission_entries')->insert($rows);

    $draft = app(DraftEditor::class)->create('Perf', owner());
    $settings = $draft->settings;
    $settings['books']['level_cents'][0] = 15000;
    $draft->forceFill(['settings' => $settings])->save();
    $sim = PlanSimulation::create(['plan_draft_id' => $draft->id, 'period_from' => $today->copy()->subDays(25)->toDateString(), 'period_to' => $today->toDateString()]);

    $start = hrtime(true);
    app(SimulationRunner::class)->run($sim);
    $seconds = (hrtime(true) - $start) / 1e9;
    $lines = DB::table('commission_entries')->count();

    fwrite(STDERR, sprintf("\n%d orders · %d ledger lines · simulated in %.1f s · peak memory %d MB\n", $orders, $lines, $seconds, intdiv(memory_get_peak_usage(true), 1048576)));

    expect($sim->fresh()->status)->toBe(PlanSimulation::DONE)
        ->and($seconds)->toBeLessThan(60);
})->group('performance');
