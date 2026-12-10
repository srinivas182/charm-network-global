<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutBatch;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutResult;
use App\Domain\Payouts\PayoutService;
use App\Http\Auth\StepUpCode;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * A7 · Escrow and payouts: what is owed, today's draft batch (who is paid and who is blocked,
 * with the reason), funding and approval, and the history of every batch.
 */
final class PayoutsController
{
    public function index(PayoutProviders $providers): Response
    {
        $now = now();
        $draft = PayoutBatch::query()->where('status', PayoutBatch::DRAFT)->with('payouts.member.user:id,name', 'payouts.account')->latest('id')->first();

        try {
            $sender = $providers->active()->name();
        } catch (IntegrationNotConfigured) {
            $sender = null;
        }

        return Inertia::render('admin/payouts', [
            'provider' => $providers->chosen(),
            'sender' => $sender,
            'owed' => [
                'heldCents' => (int) CommissionEntry::query()->where('release_at', '>', $now)->sum('net_cents'),
                'availableCents' => (int) CommissionEntry::query()->where('release_at', '<=', $now)->sum('net_cents'),
                'paidOutCents' => -(int) CommissionEntry::query()->whereIn('kind', [CommissionEntry::PAYOUT, CommissionEntry::PAYOUT_RETURN])->sum('net_cents'),
            ],
            'draft' => $draft === null ? null : [
                'id' => $draft->id,
                'count' => $draft->count,
                'totalCents' => $draft->total_cents,
                'preparedAt' => $draft->updated_at?->toIso8601String(),
                'items' => $draft->payouts->map(fn (Payout $p): array => [
                    'memberId' => $p->member_id,
                    'name' => $p->member->user->name,
                    'cents' => $p->amount_cents,
                    'account' => $p->account->masked(),
                ])->all(),
            ],
            'blocked' => Cache::get('payouts.blocked', []),
            'needsCheck' => Payout::query()->with('member.user:id,name')->where('status', Payout::SENT)->whereNotNull('failure')->latest('id')->limit(50)->get()
                ->map(fn (Payout $p): array => ['id' => $p->id, 'memberId' => $p->member_id, 'name' => $p->member->user->name, 'cents' => $p->amount_cents, 'note' => (string) $p->failure])->all(),
            'batches' => PayoutBatch::query()->where('status', '!=', PayoutBatch::DRAFT)->withCount([
                'payouts as paid_count' => fn ($q) => $q->where('status', Payout::PAID),
                'payouts as failed_count' => fn ($q) => $q->where('status', Payout::FAILED),
            ])->latest('id')->limit(20)->get()->map(fn (PayoutBatch $b): array => [
                'id' => $b->id,
                'provider' => $b->provider,
                'status' => $b->status,
                'count' => $b->count,
                'totalCents' => $b->total_cents,
                'paid' => (int) $b->getAttribute('paid_count'),
                'failed' => (int) $b->getAttribute('failed_count'),
                'funding' => $b->funding_reference,
                'approvedAt' => $b->approved_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function prepare(PayoutService $payouts): RedirectResponse
    {
        $result = $payouts->draft();
        Cache::put('payouts.blocked', $result['blocked'], now()->addDay());

        return back()->with('status', $result['batch'] === null || $result['batch']->count === 0
            ? 'Nobody is ready to be paid right now.'.(count($result['blocked']) > 0 ? ' '.count($result['blocked']).' member(s) are blocked; see why below.' : '')
            : "Draft batch ready: {$result['batch']->count} payout(s).");
    }

    public function approve(Request $request, PayoutBatch $batch, PayoutService $payouts, StepUpCode $stepUp): RedirectResponse
    {
        $data = $request->validate([
            'funding_reference' => ['required', 'string', 'min:3', 'max:120'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $stepUp->verify($user, $data['code']);

        try {
            $batch = $payouts->approve($batch, (string) $data['funding_reference'], $user);
        } catch (InvalidArgumentException|IntegrationNotConfigured $e) {
            throw ValidationException::withMessages(['funding_reference' => $e->getMessage()]);
        }

        return back()->with('status', "Batch {$batch->id} approved: {$batch->count} payout(s) are being sent.");
    }

    /** A payout left "to check": finance confirms in the provider's portal whether it was paid. */
    public function resolve(Request $request, Payout $payout, PayoutService $payouts, StepUpCode $stepUp, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:paid,failed'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless($payout->status === Payout::SENT && $payout->failure !== null, 404);
        $stepUp->verify($user, (string) $data['code']);

        $payouts->settle($payout, new PayoutResult($data['outcome'] === 'paid' ? 'paid' : 'failed', $payout->provider_ref, 'Checked by finance: '.$data['reason']));
        $audit->record('payouts.resolved', $payout->member, (string) $data['reason'], ['payout' => $payout->id, 'outcome' => $data['outcome']], $user);

        return back()->with('status', $data['outcome'] === 'paid' ? 'Recorded as paid.' : 'Recorded as not paid: the money is back in the member\'s wallet.');
    }
}
