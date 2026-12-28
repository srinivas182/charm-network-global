<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Commerce\FeeSchedule;
use App\Domain\Compliance\MemberOverride;
use App\Domain\Compliance\Overrides;
use App\Domain\Members\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * A9 · Member overrides (Owner only): extend a restart window, keep a position, waive an
 * installment. Each needs a reason; all are audited and listed here.
 */
final class OverridesController
{
    public function index(Request $request): Response
    {
        $id = (int) $request->query('member', 0);
        $member = $id > 0 ? Member::query()->with('user:id,name')->find($id) : null;

        return Inertia::render('admin/overrides', [
            'member' => $member === null ? null : [
                'id' => $member->id,
                'name' => $member->user->name,
                'status' => $member->status,
                'restartDeadline' => $member->restart_deadline?->toDateString(),
                'dueFees' => FeeSchedule::query()->where('member_id', $member->id)->whereIn('status', [FeeSchedule::DUE, FeeSchedule::FAILED])->orderBy('due_on')
                    ->get()->map(fn (FeeSchedule $f): array => ['id' => $f->id, 'sequence' => $f->sequence, 'dueOn' => $f->due_on->toDateString(), 'cents' => $f->amount_cents])->all(),
            ],
            'search' => $id > 0 ? (string) $id : '',
            'overrides' => MemberOverride::query()->with(['member.user:id,name', 'author:id,name'])
                ->when($member !== null, fn ($q) => $q->where('member_id', $member?->id))
                ->latest('id')->limit(50)->get()->map(fn (MemberOverride $o): array => [
                    'id' => $o->id,
                    'member' => ['id' => $o->member_id, 'name' => $o->member->user->name],
                    'type' => $o->type,
                    'details' => $o->details,
                    'reason' => $o->reason,
                    'expiresAt' => $o->expires_at?->toIso8601String(),
                    'by' => $o->author->name,
                    'at' => $o->created_at?->toIso8601String(),
                    'active' => $o->isActive(),
                ])->all(),
        ]);
    }

    public function store(Request $request, Member $member, Overrides $overrides): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in([MemberOverride::EXTEND_RESTART, MemberOverride::KEEP_POSITION, MemberOverride::WAIVE_INSTALMENT])],
            'until' => ['nullable', 'date'],
            'fee_id' => ['nullable', 'integer'],
            'expires_at' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $overrides->grant($member, (string) $data['type'], array_filter(['until' => $data['until'] ?? null, 'fee_id' => $data['fee_id'] ?? null]), (string) $data['reason'],
                isset($data['expires_at']) ? CarbonImmutable::parse((string) $data['expires_at'])->endOfDay() : null, $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['type' => $e->getMessage()]);
        }

        return back()->with('status', 'Override saved and recorded in the audit log.');
    }

    public function revoke(Request $request, MemberOverride $override, Overrides $overrides): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $overrides->revoke($override, (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Override revoked.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
