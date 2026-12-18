<?php

declare(strict_types=1);

namespace App\Domain\Members;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Payouts\PayoutService;
use App\Domain\Risk\RiskCase;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Member 360 (A2 drill-down): everything support needs about one member, one tab at a time.
 * Read-only apart from staff notes. Each tab is loaded on its own so the page stays fast.
 */
final class Member360
{
    public const TABS = ['summary', 'orders', 'clothing', 'commissions', 'wallet', 'compliance', 'risk', 'notes', 'activity'];

    public function __construct(
        private readonly GenealogyRepository $genealogy,
        private readonly Wallet $wallet,
        private readonly PayoutService $payouts,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> */
    public function header(Member $m): array
    {
        $m->loadMissing(['user', 'sponsor.user:id,name']);
        $cycle = $m->openCycle();

        return [
            'id' => $m->id, 'name' => $m->user->name, 'username' => $m->username, 'status' => $m->status,
            'joinedAt' => $m->joined_at->toIso8601String(), 'activatedAt' => $m->activated_at?->toIso8601String(),
            'sponsor' => $m->sponsor === null ? null : ['id' => $m->sponsor->id, 'name' => $m->sponsor->user->name],
            'cycle' => $cycle === null ? null : ['number' => $cycle->number, 'startsOn' => $cycle->starts_on->toDateString(),
                'endsOn' => $cycle->ends_on->toDateString(), 'cpRank' => $cycle->cp_rank, 'clothing' => Money::cents($cycle->clothing_cents)->format()],
            'restartDeadline' => $m->restart_deadline?->toDateString(),
            'openRiskCases' => DB::table('risk_case_members')->join('risk_cases', 'risk_cases.id', '=', 'risk_case_id')
                ->where('member_id', $m->id)->where('status', RiskCase::OPEN)->count(),
            'pinnedNotes' => MemberNote::query()->where('member_id', $m->id)->where('pinned', true)->latest('id')->limit(3)->pluck('body')->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function summary(Member $m): array
    {
        $m->loadMissing(['user', 'subscription']);
        $balances = $this->wallet->balances($m);

        return [
            'contact' => ['email' => self::maskEmail($m->user->email), 'emailVerified' => $m->user->email_verified_at !== null,
                'phoneVerified' => $m->user->phone_verified_at !== null, 'lastLoginAt' => $m->user->last_login_at?->toIso8601String()],
            'team' => ['directs' => $m->directs()->count(), 'size' => $this->genealogy->downlineSize($m->id), 'levels' => $this->genealogy->levelCounts($m->id)],
            'autoship' => $m->subscription === null ? null : ['status' => $m->subscription->status, 'nextChargeOn' => $m->subscription->next_charge_on->toDateString()],
            'money' => ['earned' => $balances['earned']->format(), 'available' => $balances['available']->format(), 'held' => $balances['held']->format(),
                'paidOut' => $this->wallet->paidOut($m)->format()],
            'cycles' => $m->cycles()->latest('number')->limit(6)->get()->map(fn ($c): array => ['number' => $c->number, 'startsOn' => $c->starts_on->toDateString(),
                'endsOn' => $c->ends_on->toDateString(), 'books' => $c->books_order_id !== null, 'cpRank' => $c->cp_rank,
                'clothing' => Money::cents($c->clothing_cents)->format(), 'closed' => $c->closed_at !== null])->all(),
            'annualPlan' => $m->annual_plan,
        ];
    }

    /** @return array<string, mixed> */
    public function orders(Member $m): array
    {
        return [
            'orders' => DB::table('orders')->where('member_id', $m->id)->latest('id')->limit(50)
                ->get(['id', 'reference', 'source', 'status', 'books_quantity', 'total_cents', 'tax_status', 'paid_at', 'created_at'])
                ->map(fn ($o): array => ['id' => (int) $o->id, 'reference' => (string) $o->reference, 'source' => (string) $o->source, 'status' => (string) $o->status,
                    'books' => (int) $o->books_quantity, 'total' => Money::cents((int) $o->total_cents)->format(),
                    'fulfilment' => DB::table('fulfilments')->where('order_id', $o->id)->value('status'),
                    'at' => self::iso($o->paid_at ?? $o->created_at)])->all(),
            'subscription' => ($sub = DB::table('subscriptions')->where('member_id', $m->id)->first(['status', 'next_charge_on', 'failed_attempts', 'next_retry_on', 'skip_until'])) === null
                ? null : ['status' => (string) $sub->status, 'nextChargeOn' => (string) $sub->next_charge_on, 'failedAttempts' => (int) $sub->failed_attempts,
                    'nextRetryOn' => $sub->next_retry_on, 'skipUntil' => $sub->skip_until],
        ];
    }

    /** @return array<string, mixed> */
    public function clothing(Member $m): array
    {
        $rows = DB::table('shopify_orders')->where(fn ($q) => $q->where('credited_member_id', $m->id)->orWhere('buyer_member_id', $m->id))
            ->latest('ordered_at')->limit(50)->get(['name', 'buyer_member_id', 'credited_member_id', 'attribution', 'volume_cents', 'refunded_cents', 'status', 'ordered_at']);

        return ['orders' => $rows->map(fn ($o): array => ['name' => (string) $o->name, 'own' => (int) $o->buyer_member_id === $m->id,
            'creditedTo' => $o->credited_member_id === null ? null : (int) $o->credited_member_id, 'attribution' => (string) $o->attribution,
            'volume' => Money::cents((int) $o->volume_cents)->format(), 'refunded' => Money::cents((int) $o->refunded_cents)->format(),
            'status' => (string) $o->status, 'at' => self::iso($o->ordered_at)])->all()];
    }

    /** @return array<string, mixed> */
    public function commissions(Member $m, ?string $kind, int $page): array
    {
        $q = CommissionEntry::query()->where('member_id', $m->id)->when($kind !== null, fn ($q) => $q->where('kind', $kind));
        $p = $q->latest('id')->paginate(50, ['*'], 'page', $page);

        return [
            'kind' => $kind,
            'kinds' => DB::table('commission_entries')->where('member_id', $m->id)->groupBy('kind')->pluck(DB::raw('COUNT(*)'), 'kind')->map(fn ($n): int => (int) $n)->all(),
            'entries' => collect($p->items())->map(fn (CommissionEntry $e): array => ['id' => $e->id, 'kind' => $e->kind, 'level' => $e->level,
                'source' => $e->source_ref, 'buyer' => $e->buyer_member_id, 'rule' => $e->rule_code, 'detail' => $e->rule_detail,
                'gross' => Money::cents($e->gross_cents)->format(), 'net' => Money::cents($e->net_cents)->format(), 'netCents' => $e->net_cents,
                'plan' => $e->plan_version, 'earnedAt' => $e->earned_at->toIso8601String(), 'releaseAt' => $e->release_at->toIso8601String()])->all(),
            'page' => $p->currentPage(), 'lastPage' => $p->lastPage(), 'total' => $p->total(),
        ];
    }

    /** @return array<string, mixed> */
    public function wallet(Member $m): array
    {
        $b = $this->wallet->balances($m);

        return [
            'available' => $b['available']->format(), 'held' => $b['held']->format(), 'earned' => $b['earned']->format(), 'paidOut' => $this->wallet->paidOut($m)->format(),
            'frozen' => $b['available']->isNegative(),
            'nextRelease' => $b['nextRelease'] === null ? null : ['at' => $b['nextRelease']['at']->toIso8601String(), 'amount' => $b['nextRelease']['amount']->format()],
            'blockers' => $this->payouts->blockersFor([$m->id])[$m->id] ?? [],
            'payouts' => DB::table('payouts')->where('member_id', $m->id)->latest('id')->limit(20)->get(['id', 'amount_cents', 'status', 'failure', 'created_at'])
                ->map(fn ($p): array => ['id' => (int) $p->id, 'amount' => Money::cents((int) $p->amount_cents)->format(), 'status' => (string) $p->status,
                    'failure' => $p->failure, 'at' => self::iso($p->created_at)])->all(),
            'account' => ($acc = DB::table('payout_accounts')->where('member_id', $m->id)->whereNull('replaced_at')->latest('id')->first(['provider', 'confirmed_at'])) === null
                ? null : ['provider' => (string) $acc->provider, 'confirmedAt' => self::iso($acc->confirmed_at)],
        ];
    }

    /** @return array<string, mixed> */
    public function compliance(Member $m): array
    {
        return [
            'taxForms' => DB::table('tax_forms')->where('member_id', $m->id)->latest('id')->limit(5)
                ->get(['form', 'status', 'legal_name', 'tin_type', 'tin_last4', 'country', 'signed_at', 'review_note'])
                ->map(fn ($t): array => ['form' => strtoupper((string) $t->form), 'status' => (string) $t->status, 'legalName' => (string) $t->legal_name,
                    'tin' => $t->tin_last4 === null ? '—' : strtoupper((string) $t->tin_type).' •••'.$t->tin_last4, 'country' => (string) $t->country,
                    'signedAt' => self::iso($t->signed_at), 'note' => $t->review_note])->all(),
            'kyc' => DB::table('kyc_checks')->where('member_id', $m->id)->latest('id')->limit(5)->get(['status', 'document_type', 'reviewed_at', 'created_at'])
                ->map(fn ($k): array => ['status' => (string) $k->status, 'document' => str_replace('_', ' ', (string) $k->document_type),
                    'submittedAt' => self::iso($k->created_at), 'reviewedAt' => self::iso($k->reviewed_at)])->all(),
            'agreements' => DB::table('agreement_acceptances')->where('user_id', $m->user_id)->orderBy('accepted_at')
                ->get(['document', 'version', 'accepted_at'])->map(fn ($a): array => ['document' => (string) $a->document, 'version' => (string) $a->version, 'at' => self::iso($a->accepted_at)])->all(),
            'overrides' => DB::table('member_overrides')->where('member_id', $m->id)->latest('id')->limit(10)->get(['type', 'reason', 'expires_at', 'revoked_at', 'created_at'])
                ->map(fn ($o): array => ['type' => str_replace('_', ' ', (string) $o->type), 'reason' => (string) $o->reason, 'expiresAt' => self::iso($o->expires_at),
                    'revoked' => $o->revoked_at !== null, 'at' => self::iso($o->created_at)])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function risk(Member $m): array
    {
        return ['cases' => DB::table('risk_case_members')->join('risk_cases', 'risk_cases.id', '=', 'risk_case_id')->where('member_id', $m->id)
            ->orderByDesc('risk_cases.last_seen_at')->get(['risk_cases.id', 'rule', 'severity', 'status', 'hold', 'summary', 'last_seen_at'])
            ->map(fn ($c): array => ['id' => (int) $c->id, 'rule' => RiskCase::RULES[$c->rule] ?? (string) $c->rule, 'severity' => (string) $c->severity,
                'status' => (string) $c->status, 'hold' => (bool) $c->hold, 'summary' => (string) $c->summary, 'lastSeen' => self::iso($c->last_seen_at)])->all()];
    }

    /** @return array<string, mixed> */
    public function notes(Member $m): array
    {
        return ['notes' => MemberNote::query()->with('author:id,name')->where('member_id', $m->id)->orderByDesc('pinned')->latest('id')->limit(100)->get()
            ->map(fn (MemberNote $n): array => ['id' => $n->id, 'body' => $n->body, 'pinned' => $n->pinned, 'author' => $n->author->name ?? 'Staff',
                'at' => $n->created_at->toIso8601String()])->all()];
    }

    /**
     * One timeline: staff actions on the member, messages sent to them, support tickets and agreements.
     *
     * @return array<string, mixed>
     */
    public function activity(Member $m): array
    {
        $events = [];
        $audit = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('target_type', $m->getMorphClass())->where('target_id', (string) $m->id))
                ->orWhere(fn ($w) => $w->where('target_type', $m->user->getMorphClass())->where('target_id', (string) $m->user_id)))
            ->orderByDesc('audit_logs.id')->limit(100)->get(['audit_logs.action', 'audit_logs.reason', 'audit_logs.created_at', 'users.name as actor']);
        foreach ($audit as $a) {
            $events[] = ['type' => 'staff', 'title' => str_replace(['.', '_'], [' · ', ' '], (string) $a->action), 'detail' => $a->reason, 'by' => $a->actor ?? 'System', 'at' => self::iso($a->created_at)];
        }

        // Messages are grouped per kind and day, so a busy day of commission alerts is one line.
        $messages = DB::table('notifications')->where('notifiable_type', $m->user->getMorphClass())->where('notifiable_id', $m->user_id)
            ->groupBy('type', DB::raw('DATE(created_at)'))->orderByDesc(DB::raw('MAX(created_at)'))->limit(60)
            ->get(['type', DB::raw('MAX(created_at) as last_at'), DB::raw('COUNT(*) as n')]);
        foreach ($messages as $n) {
            $name = trim((string) preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename((string) $n->type)));
            $events[] = ['type' => 'message', 'title' => 'Sent: '.$name.((int) $n->n > 1 ? ' × '.$n->n : ''), 'detail' => null, 'by' => 'Platform', 'at' => self::iso($n->last_at)];
        }

        foreach (DB::table('support_tickets')->where('member_id', $m->id)->latest('id')->limit(30)->get(['subject', 'status', 'created_at']) as $t) {
            $events[] = ['type' => 'ticket', 'title' => 'Support: '.$t->subject, 'detail' => 'Status: '.$t->status, 'by' => 'Member', 'at' => self::iso($t->created_at)];
        }

        usort($events, fn (array $a, array $b): int => strcmp((string) $b['at'], (string) $a['at']));

        return ['events' => array_slice($events, 0, 150)];
    }

    public function addNote(Member $m, string $body, bool $pinned, User $actor): MemberNote
    {
        $body = trim($body);
        if (mb_strlen($body) < 3) {
            throw new InvalidArgumentException('Write a note of at least 3 characters.');
        }

        $note = MemberNote::create(['member_id' => $m->id, 'author_id' => $actor->id, 'body' => mb_substr($body, 0, 2000), 'pinned' => $pinned]);
        $this->audit->record('member.note_added', $m, 'Staff note', ['note_id' => $note->id, 'pinned' => $pinned], $actor);

        return $note;
    }

    public function pin(MemberNote $note, bool $pinned, User $actor): void
    {
        $note->forceFill(['pinned' => $pinned])->save();
        $this->audit->record($pinned ? 'member.note_pinned' : 'member.note_unpinned', $note->member, 'Staff note '.($pinned ? 'pinned' : 'unpinned'), ['note_id' => $note->id], $actor);
    }

    private static function maskEmail(string $email): string
    {
        // Staff who may edit contact details see the full address, as on A2 (test observation).
        if (Gate::allows('members.edit_contact')) {
            return $email;
        }

        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }

    private static function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value, 'UTC')->toIso8601String();
    }
}
