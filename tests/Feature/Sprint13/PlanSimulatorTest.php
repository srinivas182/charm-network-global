<?php

use App\Domain\Commerce\Order;
use App\Domain\Commissions\CommissionEngine;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\CompPlan\CompPlanVersion;
use App\Domain\CompPlan\Simulation\DraftEditor;
use App\Domain\CompPlan\Simulation\DraftPublisher;
use App\Domain\CompPlan\Simulation\PlanDraft;
use App\Domain\CompPlan\Simulation\PlanSimulation;
use App\Domain\CompPlan\Simulation\SimulationRunner;
use App\Domain\Members\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

/** Draft values as the editor form sends them, starting from the draft's own settings. */
function draftValues(PlanDraft $draft, array $overrides = []): array
{
    $s = $draft->settings;

    return array_replace([
        'books_level_cents' => $s['books']['level_cents'],
        'clothing_qualifying_min_cents' => $s['clothing']['qualifying_min_cents'],
        'brackets' => $s['clothing']['brackets'],
        'deflation_bracket_cents' => $s['deflation']['bracket_cents'],
        'deflation_levels' => $s['deflation']['levels'],
        'hold_days' => $s['payouts']['hold_days'],
        'rules' => $s['rules'],
    ], $overrides);
}

function simulate(PlanDraft $draft): PlanSimulation
{
    $today = now('America/New_York');
    $sim = PlanSimulation::create(['plan_draft_id' => $draft->id, 'period_from' => $today->copy()->subDays(30)->toDateString(), 'period_to' => $today->toDateString(), 'created_by' => owner()->id]);
    app(SimulationRunner::class)->run($sim);

    return $sim->fresh();
}

/** A sponsor line with Books and clothing activity, a dormant upline and a refund. */
function busyHistory(): array
{
    [$a, $b, $c, $d] = sponsorLine(4);
    $buyers = [activeMember($d), activeMember($d), activeMember($c)];
    wearOrder($b, '150.00');
    wearOrder($d, '220.00');
    wearOrder($buyers[0], '320.00');
    wearOrder($buyers[0], '90.00');
    $c->forceFill(['status' => Member::STATUS_DORMANT])->save();
    $late = activeMember($d);
    $order = Order::query()->where('member_id', $late->id)->latest('id')->firstOrFail();
    app(CommissionEngine::class)->reverse('books_order', $order->id, 'refund');
    activeMember($d); // bought while C is dormant: C's level rolls up to B

    return compact('a', 'b', 'c', 'd', 'buyers', 'late');
}

it('replays real history to the cent: an unchanged draft changes nothing', function () {
    busyHistory();
    $ledgerBefore = CommissionEntry::query()->count();
    $draft = app(DraftEditor::class)->create('Unchanged', owner());

    $sim = simulate($draft);

    expect($sim->status)->toBe(PlanSimulation::DONE)
        ->and($sim->summary['accuracy']['mismatched'])->toBe(0)
        ->and($sim->summary['accuracy']['ledger_cents'])->toBe($sim->summary['accuracy']['replay_cents'])
        ->and($sim->summary['change_cents'])->toBe(0)
        ->and($sim->summary['current_cents'])->toBeGreaterThan(0)
        ->and($sim->summary['members']['gain'] + $sim->summary['members']['lose'])->toBe(0)
        ->and($sim->summary['estimated_lines'])->toBe(0)
        ->and(CommissionEntry::query()->count())->toBe($ledgerBefore); // the ledger is never touched
});

it('shows exactly who gains when the Level 1 Books amount goes up', function () {
    $h = busyHistory();
    $draft = app(DraftEditor::class)->create('L1 to $150', owner());
    $values = draftValues($draft);
    $values['books_level_cents'][0] = 15000;
    app(DraftEditor::class)->update($draft, $values, owner());

    $sim = simulate($draft);
    $l1BooksLines = CommissionEntry::query()->where(['kind' => 'books', 'level' => 1])->whereNull('reverses_id')->count();
    $reversedL1 = CommissionEntry::query()->where(['kind' => 'reversal', 'level' => 1])->count();

    expect($sim->summary['change_cents'])->toBe(($l1BooksLines - $reversedL1) * (15000 - 13333))
        ->and($sim->summary['by_level'][1]['proposed_cents'] - $sim->summary['by_level'][1]['current_cents'])->toBe($l1BooksLines * 1667)
        ->and($sim->summary['by_level'][2]['proposed_cents'])->toBe($sim->summary['by_level'][2]['current_cents'])
        ->and($sim->summary['members']['lose'])->toBe(0);

    $dLine = DB::table('plan_simulation_members')->where(['plan_simulation_id' => $sim->id, 'member_id' => $h['d']->id])->first();
    expect($dLine->change_cents)->toBeGreaterThan(0);
});

it('moves money between members when a dormant upline\'s share is kept by CNG instead of rolling up', function () {
    $h = busyHistory();
    $draft = app(DraftEditor::class)->create('Company keeps', owner());
    $values = draftValues($draft);
    $values['rules']['books_unqualified_upline'] = 'company';
    app(DraftEditor::class)->update($draft, $values, owner());

    $sim = simulate($draft);

    expect($sim->summary['change_cents'])->toBeLessThan(0)
        ->and($sim->summary['members']['lose'])->toBeGreaterThan(0);
});

it('re-ranks clothing purchases when the brackets change', function () {
    busyHistory();
    $draft = app(DraftEditor::class)->create('Richer clothing', owner());
    $values = draftValues($draft);
    $values['brackets'] = array_map(fn (array $b) => [...$b, 'level_cents' => array_map(fn (int $c) => $c * 2, $b['level_cents'])], $values['brackets']);
    app(DraftEditor::class)->update($draft, $values, owner());

    $sim = simulate($draft);

    expect($sim->summary['by_type']['clothing']['proposed_cents'])->toBe($sim->summary['by_type']['clothing']['current_cents'] * 2)
        ->and($sim->summary['by_type']['books']['proposed_cents'])->toBe($sim->summary['by_type']['books']['current_cents']);
});

it('refuses impossible drafts and warns about likely mistakes', function () {
    $draft = app(DraftEditor::class)->create('Bad', owner());
    $values = draftValues($draft);
    $values['brackets'][1]['min_cents'] += 500; // gap between CP1 and CP2

    expect(fn () => app(DraftEditor::class)->update($draft, $values, owner()))->toThrow(InvalidArgumentException::class);

    $values = draftValues($draft->fresh());
    $values['books_level_cents'][1] = 20000; // Level 2 above Level 1
    app(DraftEditor::class)->update($draft->fresh(), $values, owner());
    expect(simulate($draft->fresh())->summary['checks'])->toContain('Books Level 2 pays more than Level 1.');
});

it('publishes exactly what was simulated, from a future day, with a reason, once', function () {
    $draft = app(DraftEditor::class)->create('L1 to $140', owner());
    $values = draftValues($draft);
    $values['books_level_cents'][0] = 14000;
    app(DraftEditor::class)->update($draft, $values, owner());
    $publisher = app(DraftPublisher::class);
    $tomorrow = now('America/New_York')->addDay()->toDateString();

    expect(fn () => $publisher->publish($draft->fresh(), $tomorrow, 'Raise L1', owner()))->toThrow(InvalidArgumentException::class, 'Run a simulation');

    $this->travel(1)->seconds();
    simulate($draft->fresh());
    expect(fn () => $publisher->publish($draft->fresh(), now('America/New_York')->toDateString(), 'Raise L1', owner()))->toThrow(InvalidArgumentException::class, 'tomorrow');

    $version = $publisher->publish($draft->fresh(), $tomorrow, 'Raise L1', owner());

    expect($version->settings['books']['level_cents'][0])->toBe(14000)
        ->and($version->toPlan()->booksAmountForLevel(1)->cents)->toBe(14000)
        ->and(DB::table('audit_logs')->where('action', 'comp_plan.published')->exists())->toBeTrue()
        ->and($draft->fresh()->published_version)->toBe($version->version);
    expect(fn () => $publisher->publish($draft->fresh(), $tomorrow, 'again', owner()))->toThrow(InvalidArgumentException::class, 'already published');

    // Until tomorrow, today's purchases still pay the old amount.
    [$up] = sponsorLine(1);
    activeMember($up);
    expect(CommissionEntry::query()->where(['member_id' => $up->id, 'kind' => 'books'])->value('net_cents'))->toBe(13333);
    expect(CompPlanVersion::query()->count())->toBeGreaterThan(1);
});

describe('screens', function () {
    it('lets comp-plan staff draft, simulate, inspect and export, and keeps others out', function () {
        $h = busyHistory();
        $boss = owner();

        $this->actingAs($boss)->get('/admin/comp-plan/simulator')->assertOk()->assertInertia(fn ($p) => $p->component('admin/plan-simulator'));
        $this->post('/admin/comp-plan/drafts', ['name' => 'L1 to $150'])->assertRedirect();
        $draft = PlanDraft::query()->latest('id')->firstOrFail();

        $values = draftValues($draft);
        $values['books_level_cents'][0] = 15000;
        $this->put("/admin/comp-plan/drafts/{$draft->id}", $values)->assertSessionHasNoErrors();
        $this->get("/admin/comp-plan/drafts/{$draft->id}")->assertInertia(fn ($p) => $p->component('admin/plan-draft')
            ->where('changes.0.what', 'Books, per level')->where('changes.0.to', fn ($v) => str_starts_with($v, '$150.00'))->where('draft.settings.books.level_cents.0', 15000));

        $this->travel(1)->seconds();
        $from = now('America/New_York')->subDays(30)->toDateString();
        $to = now('America/New_York')->toDateString();
        $this->post("/admin/comp-plan/drafts/{$draft->id}/simulate", compact('from', 'to'))->assertRedirect(); // sync queue runs it
        $sim = PlanSimulation::query()->latest('id')->firstOrFail();
        expect($sim->status)->toBe(PlanSimulation::DONE);

        $this->get("/admin/comp-plan/simulations/{$sim->id}")->assertInertia(fn ($p) => $p->component('admin/plan-simulation')
            ->where('simulation.summary.accuracy.mismatched', 0)->has('winners.0')->where('losers', []));
        $this->getJson("/admin/comp-plan/simulations/{$sim->id}/members/{$h['d']->id}")->assertOk()->assertJsonPath('lines.0.proposedDetail', fn ($d) => str_contains((string) $d, 'Books'));
        $this->getJson("/admin/comp-plan/simulations/{$sim->id}/members?q={$h['d']->id}")->assertJsonPath('0.memberId', $h['d']->id);
        $csv = $this->get("/admin/comp-plan/simulations/{$sim->id}/csv")->assertOk()->streamedContent();
        expect($csv)->toStartWith("\xEF\xBB\xBFmember_id,name,current,proposed,change,lines")->toContain((string) $h['d']->id);

        // Support staff can look but not change; members cannot see it at all.
        $this->actingAs(staff('support'))->post('/admin/comp-plan/drafts', ['name' => 'Sneaky'])->assertForbidden();
        $this->actingAs($h['d']->user)->get('/admin/comp-plan/simulator')->assertForbidden();
    });

    it('publishes from the screen only with a code and a reason', function () {
        $draft = app(DraftEditor::class)->create('L1 to $145', owner());
        $values = draftValues($draft);
        $values['books_level_cents'][0] = 14500;
        app(DraftEditor::class)->update($draft, $values, owner());
        $this->travel(1)->seconds();
        simulate($draft->fresh());
        $tomorrow = now('America/New_York')->addDay()->toDateString();

        $this->actingAs(owner())->post("/admin/comp-plan/drafts/{$draft->id}/publish", ['effective_on' => $tomorrow, 'reason' => 'Approved', 'code' => '000000'])->assertSessionHasErrors();
        expect($draft->fresh()->published_version)->toBeNull();

        $this->post("/admin/comp-plan/drafts/{$draft->id}/publish", ['effective_on' => $tomorrow, 'reason' => 'Approved by William', 'code' => smsCodeFor(owner())])->assertRedirect('/admin/comp-plan');
        expect($draft->fresh()->published_version)->not->toBeNull();
    });
});

it('reaches uplines the engine never looked at, and marks those lines as estimated', function () {
    $line = sponsorLine(6); // [0] is the top
    setPlanRules(['books_unqualified_upline' => 'company']);
    $line[3]->forceFill(['status' => Member::STATUS_DORMANT])->save();
    activeMember($line[5]); // CNG keeps the dormant member's level, so the walk ends one upline early

    $draft = app(DraftEditor::class)->create('Back to roll-up', owner());
    $values = draftValues($draft);
    $values['rules']['books_unqualified_upline'] = 'roll_up';
    app(DraftEditor::class)->update($draft, $values, owner());
    $sim = simulate($draft);

    $top = DB::table('plan_simulation_lines')->where(['plan_simulation_id' => $sim->id, 'member_id' => $line[0]->id])->where('proposed_cents', '>', 0)->where('current_cents', 0)->first();

    expect($sim->summary['accuracy']['mismatched'])->toBe(0)
        ->and($sim->summary['estimated_lines'])->toBeGreaterThan(0)
        ->and($top)->not->toBeNull()
        ->and((bool) $top->estimated)->toBeTrue();
});

it('pays restart purchases in the simulation when the draft says they pay', function () {
    [$sponsor, $member] = sponsorLine(2);
    $member->forceFill(['status' => Member::STATUS_DORMANT, 'restart_deadline' => now()->addDays(10)->toDateString()])->save();
    $this->actingAs($member->user)->post('/books/buy', ['ship_to' => shipToUs(), 'checkout_key' => (string) Str::uuid(), 'use_saved_card' => true, 'autoship' => false, 'certify_retail_customer' => true]);
    $restart = Order::query()->where('member_id', $member->id)->latest('id')->firstOrFail();
    expect(DB::table('commission_runs')->where(['source_type' => 'books_order', 'source_id' => $restart->id])->value('outcome'))->toBe('restart_not_paid');

    $draft = app(DraftEditor::class)->create('Restarts pay', owner());
    $values = draftValues($draft);
    $values['rules']['restart_purchase_pays'] = true;
    app(DraftEditor::class)->update($draft, $values, owner());
    $sim = simulate($draft);

    $line = DB::table('plan_simulation_lines')->where(['plan_simulation_id' => $sim->id, 'source_id' => $restart->id, 'member_id' => $sponsor->id])->first();
    expect($line)->not->toBeNull()
        ->and((int) $line->current_cents)->toBe(0)
        ->and((int) $line->proposed_cents)->toBe(13333)
        ->and((bool) $line->estimated)->toBeTrue();
});
