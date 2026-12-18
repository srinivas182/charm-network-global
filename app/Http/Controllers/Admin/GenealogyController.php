<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Genealogy\MemberMover;
use App\Domain\Members\Member;
use App\Domain\Members\SponsorResolver;
use App\Domain\Security\SmsDeliveryFailed;
use App\Domain\Security\TwoFactorService;
use App\Http\Presenters\MemberPresenter;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A3 · Genealogy — any member's tree and upline, and the Owner-only move tool. */
final class GenealogyController
{
    public function __construct(
        private readonly GenealogyRepository $genealogy,
        private readonly SponsorResolver $sponsors,
    ) {}

    public function show(Request $request): Response
    {
        $id = (int) ($request->validate(['member' => ['nullable', 'integer']])['member'] ?? $this->sponsors->root()->id);
        $member = Member::query()->with('user:id,name')->find($id) ?? $this->sponsors->root()->load('user:id,name');

        return Inertia::render('admin/genealogy', [
            'member' => array_merge(MemberPresenter::node($member), ['teamSize' => $this->genealogy->downlineSize($member->id)]),
            'levels' => $this->genealogy->levelStatusCounts($member->id),
            'children' => $this->genealogy->children($member->id)->map(fn (Member $m) => MemberPresenter::node($m))->all(),
            'upline' => $this->genealogy->uplines($member->id)->load('user:id,name')->map(fn (Member $m) => MemberPresenter::node($m))->values()->all(),
            'canMove' => Gate::allows('members.move'),
        ]);
    }

    public function children(int $member): JsonResponse
    {
        return response()->json([
            'children' => $this->genealogy->children($member)->map(fn (Member $m) => MemberPresenter::node($m))->all(),
        ]);
    }

    public function preview(Request $request, MemberMover $mover): JsonResponse
    {
        [$member, $sponsor] = $this->moveTargets($request);

        try {
            return response()->json(['preview' => $mover->preview($member, $sponsor) + [
                'memberName' => $member->user->name,
                'toSponsorName' => $sponsor->user->name,
            ]]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['new_sponsor_id' => $e->getMessage()]);
        }
    }

    /** Send an SMS code to the Owner's own phone to confirm the move. */
    public function sendCode(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $user = $this->actor($request);

        try {
            $wait = $twoFactor->send((string) $user->phone_e164);
        } catch (SmsDeliveryFailed $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }

        return response()->json(['sent' => $wait === 0, 'retryIn' => $wait]);
    }

    public function move(Request $request, MemberMover $mover, TwoFactorService $twoFactor): RedirectResponse
    {
        [$member, $sponsor] = $this->moveTargets($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500'], 'code' => ['required', 'string', 'max:12']]);
        $user = $this->actor($request);

        if (! $twoFactor->verify((string) $user->phone_e164, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right.']);
        }

        try {
            $mover->move($member, $sponsor, $data['reason'], $user);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['new_sponsor_id' => $e->getMessage()]);
        }

        // Show the new sponsor's tree, where the moved member now appears (test observation: it opened the
        // moved member's own tree, so the move did not look applied).
        return redirect()->route('admin.genealogy', ['member' => $sponsor->id])
            ->with('status', "Moved: member {$member->id} and their team now sit under {$sponsor->id}.");
    }

    /** @return array{0: Member, 1: Member} */
    private function moveTargets(Request $request): array
    {
        $data = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'new_sponsor_id' => ['required', 'integer', 'exists:members,id'],
        ]);

        return [
            Member::query()->with('user:id,name')->findOrFail((int) $data['member_id']),
            Member::query()->with('user:id,name')->findOrFail((int) $data['new_sponsor_id']),
        ];
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasVerifiedPhone(), 403);

        return $user;
    }
}
