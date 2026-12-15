<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\CompPlan\CompPlan;
use App\Domain\CompPlan\Simulation\DraftEditor;
use App\Domain\CompPlan\Simulation\DraftPublisher;
use App\Domain\CompPlan\Simulation\PlanDraft;
use App\Domain\CompPlan\Simulation\PlanSimulation;
use App\Http\Auth\StepUpCode;
use App\Jobs\RunPlanSimulation;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A10 · Plan editor & simulator: drafts, "what-if" runs on real history, and publishing. */
final class PlanSimulatorController
{
    public function index(): Response
    {
        return Inertia::render('admin/plan-simulator', [
            'screen' => ['route' => 'comp-plan', 'code' => 'A10', 'title' => 'Plan editor & simulator', 'purpose' => 'Try a comp plan change on real past orders before it pays anyone.', 'week' => 13],
            'drafts' => PlanDraft::query()->with('creator:id,name')->withCount('simulations')->latest('id')->limit(50)->get()->map(fn (PlanDraft $d): array => [
                'id' => $d->id, 'name' => $d->name, 'base' => $d->base_version, 'published' => $d->published_version,
                'simulations' => (int) $d->getAttribute('simulations_count'), 'by' => $d->creator?->name, 'updatedAt' => $d->updated_at?->toIso8601String(),
            ])->all(),
            'canChange' => Gate::allows('comp_plan.change'),
        ]);
    }

    public function create(Request $request, DraftEditor $editor): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:3', 'max:80']]);
        $draft = $editor->create((string) $data['name'], $this->user($request));

        return redirect()->route('admin.plan-drafts.show', $draft);
    }

    public function show(PlanDraft $draft, DraftEditor $editor, PlatformClock $clock): Response
    {
        $today = $clock->today();

        return Inertia::render('admin/plan-draft', [
            'draft' => ['id' => $draft->id, 'name' => $draft->name, 'base' => $draft->base_version, 'published' => $draft->published_version, 'settings' => $draft->settings, 'updatedAt' => $draft->updated_at?->toIso8601String()],
            'changes' => $editor->changes($draft),
            'simulations' => $draft->simulations()->with('creator:id,name')->latest('id')->limit(20)->get()->map(fn (PlanSimulation $s): array => self::simulation($s))->all(),
            'periods' => [
                'lastMonth' => [$today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString()],
                'last30' => [$today->subDays(30)->toDateString(), $today->toDateString()],
                'last90' => [$today->subDays(90)->toDateString(), $today->toDateString()],
            ],
            'choices' => ['recipients' => CompPlan::RECIPIENTS, 'methods' => CompPlan::MID_CYCLE_METHODS],
            'canChange' => Gate::allows('comp_plan.change'),
        ]);
    }

    public function update(Request $request, PlanDraft $draft, DraftEditor $editor): RedirectResponse
    {
        $data = $request->validate([
            'books_level_cents' => ['required', 'array', 'min:1', 'max:10'],
            'books_level_cents.*' => ['integer', 'min:0', 'max:10000000'],
            'clothing_qualifying_min_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
            'brackets' => ['required', 'array', 'min:1', 'max:40'],
            'brackets.*.rank' => ['required', 'integer', 'min:1', 'max:40'],
            'brackets.*.min_cents' => ['required', 'integer', 'min:0'],
            'brackets.*.max_cents' => ['nullable', 'integer', 'min:0'],
            'brackets.*.level_cents' => ['required', 'array'],
            'brackets.*.level_cents.*' => ['integer', 'min:0', 'max:10000000'],
            'deflation_bracket_cents' => ['required', 'integer', 'min:1'],
            'deflation_levels' => ['present', 'array'],
            'deflation_levels.*' => ['integer', 'min:2', 'max:10'],
            'hold_days' => ['required', 'integer', 'min:0', 'max:90'],
            'rules' => ['required', 'array'],
            'rules.forfeited_downline' => ['required', Rule::in(CompPlan::RECIPIENTS)],
            'rules.books_unqualified_upline' => ['required', Rule::in(['roll_up', 'company'])],
            'rules.clothing_unqualified_upline' => ['required', Rule::in(['roll_up', 'company'])],
            'rules.clothing_mid_cycle_method' => ['required', Rule::in(CompPlan::MID_CYCLE_METHODS)],
            'rules.restart_purchase_pays' => ['required', 'boolean'],
        ]);
        $data['rules'] = array_merge($draft->settings['rules'] ?? [], $data['rules']);
        $data['rules']['restart_purchase_pays'] = (bool) $data['rules']['restart_purchase_pays'];

        try {
            /** @var array{books_level_cents: list<int>, clothing_qualifying_min_cents: int, brackets: list<array{rank: int, min_cents: int, max_cents: int|null, level_cents: list<int>}>, deflation_bracket_cents: int, deflation_levels: list<int>, hold_days: int, rules: array<string, mixed>} $data */
            $editor->update($draft, $data, $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['draft' => $e->getMessage()]);
        }

        return back()->with('status', 'Draft saved. Run a simulation to see what it would have paid.');
    }

    public function destroy(Request $request, PlanDraft $draft, AuditLogger $audit): RedirectResponse
    {
        abort_if($draft->isPublished(), 422, 'Published drafts are kept as history.');
        $audit->record('comp_plan.draft_deleted', $draft, "Draft \"{$draft->name}\" deleted", [], $this->user($request));
        $draft->delete();

        return redirect()->route('admin.plan-simulator')->with('status', 'Draft deleted.');
    }

    public function simulate(Request $request, PlanDraft $draft, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date', 'before_or_equal:to'],
            'to' => ['required', 'date', 'before_or_equal:today'],
        ]);

        if (strtotime((string) $data['to']) - strtotime((string) $data['from']) > 366 * 86400) {
            throw ValidationException::withMessages(['from' => 'Choose a period of up to a year.']);
        }

        $sim = PlanSimulation::create(['plan_draft_id' => $draft->id, 'period_from' => $data['from'], 'period_to' => $data['to'], 'created_by' => $this->user($request)->id]);
        $audit->record('comp_plan.simulated', $draft, "Simulated draft \"{$draft->name}\" for {$data['from']} to {$data['to']}", ['simulation_id' => $sim->id], $this->user($request));
        RunPlanSimulation::dispatch($sim->id);

        return redirect()->route('admin.plan-simulations.show', $sim);
    }

    public function result(PlanSimulation $simulation): Response
    {
        $simulation->load('draft', 'creator:id,name');
        $names = fn (Collection $rows) => DB::table('members')->join('users', 'users.id', '=', 'members.user_id')
            ->whereIn('members.id', $rows->pluck('member_id')->all())->pluck('users.name', 'members.id');
        $top = fn (string $dir) => DB::table('plan_simulation_members')->where('plan_simulation_id', $simulation->id)
            ->where('change_cents', $dir === 'desc' ? '>' : '<', 0)->orderBy('change_cents', $dir)->limit(10)->get();
        $winners = $top('desc');
        $losers = $top('asc');
        $nameMap = $names($winners->concat($losers));
        $row = fn ($r): array => ['memberId' => (int) $r->member_id, 'name' => (string) ($nameMap[$r->member_id] ?? '#'.$r->member_id),
            'currentCents' => (int) $r->current_cents, 'proposedCents' => (int) $r->proposed_cents, 'changeCents' => (int) $r->change_cents];

        return Inertia::render('admin/plan-simulation', [
            'simulation' => self::simulation($simulation) + ['summary' => $simulation->summary, 'error' => $simulation->error],
            'draft' => ['id' => $simulation->draft->id, 'name' => $simulation->draft->name, 'base' => $simulation->draft->base_version, 'published' => $simulation->draft->published_version,
                'stale' => $simulation->draft->updated_at !== null && $simulation->created_at !== null && $simulation->draft->updated_at->gt($simulation->created_at)],
            'winners' => $winners->map($row)->all(),
            'losers' => $losers->map($row)->all(),
            'canChange' => Gate::allows('comp_plan.change'),
        ]);
    }

    public function member(PlanSimulation $simulation, int $member): JsonResponse
    {
        $lines = DB::table('plan_simulation_lines')->where(['plan_simulation_id' => $simulation->id, 'member_id' => $member])
            ->orderBy('earned_at')->limit(500)->get();
        $name = DB::table('members')->join('users', 'users.id', '=', 'members.user_id')->where('members.id', $member)->value('users.name');

        return response()->json([
            'memberId' => $member, 'name' => $name,
            'lines' => $lines->map(fn ($l): array => [
                'date' => (string) $l->earned_at, 'order' => $l->source_ref, 'kind' => $l->kind, 'level' => $l->level,
                'currentCents' => (int) $l->current_cents, 'proposedCents' => (int) $l->proposed_cents,
                'currentDetail' => $l->current_detail, 'proposedDetail' => $l->proposed_detail, 'estimated' => (bool) $l->estimated,
            ])->all(),
        ]);
    }

    public function search(Request $request, PlanSimulation $simulation): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        $q = DB::table('plan_simulation_members')->join('members', 'members.id', '=', 'plan_simulation_members.member_id')
            ->join('users', 'users.id', '=', 'members.user_id')->where('plan_simulation_id', $simulation->id);

        if ($term !== '') {
            ctype_digit($term) ? $q->where('members.id', (int) $term) : $q->where('users.name', 'like', '%'.addcslashes($term, '%_\\').'%');
        }

        return response()->json($q->orderByRaw('abs(change_cents) desc')->limit(20)->get(['members.id', 'users.name', 'current_cents', 'proposed_cents', 'change_cents'])
            ->map(fn ($r): array => ['memberId' => (int) $r->id, 'name' => (string) $r->name, 'currentCents' => (int) $r->current_cents, 'proposedCents' => (int) $r->proposed_cents, 'changeCents' => (int) $r->change_cents])->all());
    }

    public function csv(PlanSimulation $simulation, AuditLogger $audit, Request $request): StreamedResponse
    {
        $audit->record('comp_plan.simulation_exported', $simulation, 'Downloaded simulation CSV', [], $this->user($request));

        return response()->streamDownload(function () use ($simulation): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker so Excel shows names and accents correctly
            fputcsv($out, ['member_id', 'name', 'current', 'proposed', 'change', 'lines']);
            DB::table('plan_simulation_members')->join('members', 'members.id', '=', 'plan_simulation_members.member_id')
                ->join('users', 'users.id', '=', 'members.user_id')->where('plan_simulation_id', $simulation->id)
                ->orderBy('change_cents')->select(['members.id', 'users.name', 'current_cents', 'proposed_cents', 'change_cents', 'lines'])
                ->chunk(1000, function ($rows) use ($out): void {
                    foreach ($rows as $r) {
                        fputcsv($out, [$r->id, $r->name, self::dollars((int) $r->current_cents), self::dollars((int) $r->proposed_cents), self::dollars((int) $r->change_cents), $r->lines]);
                    }
                });
            fclose($out);
        }, "plan-simulation-{$simulation->id}.csv", ['Content-Type' => 'text/csv']);
    }

    public function publish(Request $request, PlanDraft $draft, DraftPublisher $publisher, StepUpCode $stepUp): RedirectResponse
    {
        $data = $request->validate([
            'effective_on' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->user($request);
        $stepUp->verify($user, (string) $data['code']);

        try {
            $version = $publisher->publish($draft, (string) $data['effective_on'], (string) $data['reason'], $user);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['publish' => $e->getMessage()]);
        }

        return redirect()->route('admin.comp-plan')->with('status', "Plan {$version->version} published. It pays from ".$version->effective_at?->toDayDateTimeString().'.');
    }

    /** @return array<string, mixed> */
    private static function simulation(PlanSimulation $s): array
    {
        return [
            'id' => $s->id, 'from' => $s->period_from->toDateString(), 'to' => $s->period_to->toDateString(), 'status' => $s->status, 'progress' => $s->progress,
            'by' => $s->creator?->name, 'createdAt' => $s->created_at?->toIso8601String(), 'finishedAt' => $s->finished_at?->toIso8601String(),
            'changeCents' => $s->summary['change_cents'] ?? null, 'ratioBp' => $s->summary['proposed_ratio_bp'] ?? null,
        ];
    }

    /** "1234" cents → "12.34" without floats (CSV for the accountant). */
    private static function dollars(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
