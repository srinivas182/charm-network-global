<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Members\Member;
use App\Domain\Payouts\PayoutService;
use App\Domain\Risk\RiskCase;
use App\Domain\Risk\RiskDecisions;
use App\Domain\Risk\RiskScanner;
use App\Domain\Risk\RiskSettings;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A17 · Risk review: fraud and abuse cases, payout holds and the check settings. */
final class RiskController
{
    public function index(Request $request, RiskSettings $settings): Response
    {
        $status = (string) $request->query('status', 'open');
        $status = in_array($status, ['open', 'held', 'confirmed', 'cleared', 'all'], true) ? $status : 'open';

        $cases = RiskCase::query()->withCount('members')
            ->when($status === 'held', fn ($q) => $q->where('hold', true)->whereIn('status', [RiskCase::OPEN, RiskCase::CONFIRMED]))
            ->when(in_array($status, ['open', 'confirmed', 'cleared'], true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE severity WHEN 'high' THEN 0 ELSE 1 END")->orderByDesc('last_seen_at')
            ->paginate(25)->withQueryString();

        return Inertia::render('admin/risk', [
            'screen' => ['route' => 'risk', 'code' => 'A17', 'title' => 'Risk review', 'purpose' => 'Linked accounts, self-referral, and chargeback abuse, with payout holds until a person decides.', 'week' => 14],
            'status' => $status,
            'counts' => [
                'open' => RiskCase::query()->where('status', RiskCase::OPEN)->count(),
                'held' => RiskCase::query()->where('hold', true)->whereIn('status', [RiskCase::OPEN, RiskCase::CONFIRMED])->count(),
                'heldMembers' => DB::table('risk_case_members')->join('risk_cases', 'risk_cases.id', '=', 'risk_case_id')
                    ->where('hold', true)->whereIn('status', [RiskCase::OPEN, RiskCase::CONFIRMED])->distinct()->count('member_id'),
                'confirmed' => RiskCase::query()->where('status', RiskCase::CONFIRMED)->count(),
                'cleared' => RiskCase::query()->where('status', RiskCase::CLEARED)->count(),
                'all' => RiskCase::query()->count(),
            ],
            'cases' => $cases->through(fn (RiskCase $c): array => self::row($c)),
            'rules' => RiskCase::RULES,
            'settings' => $settings->get(),
            'lastScan' => ($scan = DB::table('audit_logs')->where('action', 'risk.scan_run')->latest('id')->value('created_at')) === null
                ? null : CarbonImmutable::parse((string) $scan, 'UTC')->toIso8601String(),
        ]);
    }

    public function show(RiskCase $case, PayoutService $payouts): Response
    {
        $case->load('decider:id,name')->loadCount('members');
        $members = $case->members()->with(['user:id,name,email', 'sponsor.user:id,name'])->get();
        $ids = $members->pluck('id')->all();
        $earned = DB::table('commission_entries')->whereIn('member_id', $ids)->whereIn('kind', ['books', 'clothing', 'reversal'])
            ->groupBy('member_id')->pluck(DB::raw('SUM(net_cents)'), 'member_id');
        $blockers = $payouts->blockersFor(array_values(array_map('intval', $ids)));

        return Inertia::render('admin/risk-case', [
            'case' => self::row($case) + [
                'evidence' => $case->evidence, 'decisionNote' => $case->decision_note, 'decidedBy' => $case->decider?->name,
                'decidedAt' => $case->decided_at?->toIso8601String(), 'firstSeen' => $case->first_seen_at->toIso8601String(),
            ],
            'members' => $members->map(fn (Member $m): array => [
                'id' => $m->id, 'name' => $m->user->name, 'email' => $m->user->email, 'status' => $m->status,
                'joinedAt' => $m->joined_at->toIso8601String(), 'sponsor' => $m->sponsor === null ? null : ['id' => $m->sponsor->id, 'name' => $m->sponsor->user->name],
                'earnedCents' => (int) ($earned[$m->id] ?? 0), 'payoutBlockers' => $blockers[$m->id] ?? [],
            ])->all(),
            'otherCases' => DB::table('risk_case_members')->join('risk_cases', 'risk_cases.id', '=', 'risk_case_id')
                ->whereIn('member_id', $ids)->where('risk_cases.id', '!=', $case->id)->distinct()
                ->get(['risk_cases.id', 'risk_cases.rule', 'risk_cases.status', 'risk_cases.summary'])->all(),
            'history' => DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
                ->where('target_type', $case->getMorphClass())->where('target_id', (string) $case->id)->orderByDesc('audit_logs.id')->limit(20)
                ->get(['audit_logs.action', 'audit_logs.reason', 'audit_logs.created_at', 'users.name as actor'])
                ->map(fn ($h): array => ['action' => (string) $h->action, 'reason' => $h->reason, 'actor' => $h->actor,
                    'created_at' => CarbonImmutable::parse((string) $h->created_at, 'UTC')->toIso8601String()])->all(),
        ]);
    }

    public function decide(Request $request, RiskCase $case, RiskDecisions $decisions): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['clear', 'confirm', 'hold', 'release'])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $user = $this->user($request);

        try {
            match ($data['action']) {
                'clear' => $decisions->clear($case, (string) $data['reason'], $user),
                'confirm' => $decisions->confirm($case, (string) $data['reason'], $user),
                'hold' => $decisions->setHold($case, true, (string) $data['reason'], $user),
                default => $decisions->setHold($case, false, (string) $data['reason'], $user),
            };
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('status', match ($data['action']) {
            'clear' => 'Case cleared. Payouts for these members resume unless another case holds them.',
            'confirm' => 'Case confirmed. Payouts stay held.',
            'hold' => 'Payouts held while you review.',
            default => 'Payouts released. The case stays open.',
        });
    }

    public function scan(Request $request, RiskScanner $scanner, AuditLogger $audit): RedirectResponse
    {
        $found = $scanner->scanAll();
        $audit->record('risk.scan_run', null, 'Manual risk scan', ['cases_new_or_changed' => $found], $this->user($request));

        return back()->with('status', $found === 0 ? 'Scan finished: nothing new.' : "Scan finished: {$found} new or changed cases.");
    }

    public function settings(Request $request, RiskSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'max_accounts_per_card' => ['required', 'integer', 'min:1', 'max:50'],
            'max_accounts_per_device' => ['required', 'integer', 'min:1', 'max:50'],
            'max_accounts_per_address' => ['required', 'integer', 'min:1', 'max:50'],
            'chargebacks' => ['required', 'integer', 'min:1', 'max:20'],
            'chargeback_days' => ['required', 'integer', 'min:7', 'max:730'],
            'join_burst_accounts' => ['required', 'integer', 'min:2', 'max:50'],
            'join_burst_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'hold' => ['required', 'array'],
            'hold.*' => ['boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $settings->save($data, (string) $data['reason'], $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['settings' => $e->getMessage()]);
        }

        return back()->with('status', 'Settings saved. They apply from the next scan.');
    }

    /** @return array<string, mixed> */
    private static function row(RiskCase $c): array
    {
        return [
            'id' => $c->id, 'rule' => $c->rule, 'ruleLabel' => RiskCase::RULES[$c->rule] ?? $c->rule, 'severity' => $c->severity, 'status' => $c->status,
            'hold' => $c->holdsPayouts(), 'summary' => $c->summary, 'members' => (int) $c->getAttribute('members_count'),
            'amount' => Money::cents($c->amount_cents)->format(), 'lastSeen' => $c->last_seen_at->toIso8601String(),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
