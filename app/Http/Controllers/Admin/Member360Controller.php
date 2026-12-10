<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Members\Member;
use App\Domain\Members\Member360;
use App\Domain\Members\MemberNote;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A2 · Member 360: one page with everything about a member. Each tab checks its own permission. */
final class Member360Controller
{
    /** Permission needed for each tab (members.view is needed for the page itself). */
    private const TAB_CAPABILITY = [
        'summary' => 'members.view', 'orders' => 'orders.view', 'clothing' => 'orders.view', 'commissions' => 'ledger.view',
        'wallet' => 'ledger.view', 'compliance' => 'kyc.review', 'risk' => 'risk.review', 'notes' => 'members.view', 'activity' => 'audit_log.view',
    ];

    public function __construct(private readonly Member360 $m360) {}

    public function show(Request $request, Member $member): Response
    {
        $tabs = array_values(array_filter(Member360::TABS, fn (string $t): bool => Gate::allows(self::TAB_CAPABILITY[$t])
            || ($t === 'compliance' && Gate::allows('tax.view'))));
        $tab = in_array($request->query('tab'), $tabs, true) ? (string) $request->query('tab') : 'summary';
        $kind = $request->query('kind');
        $kind = is_string($kind) && in_array($kind, ['books', 'clothing', 'skipped', 'reversal', 'fee', 'chargeback_fee', 'payout', 'payout_return'], true) ? $kind : null;

        $data = match ($tab) {
            'orders' => $this->m360->orders($member),
            'clothing' => $this->m360->clothing($member),
            'commissions' => $this->m360->commissions($member, $kind, max(1, (int) $request->query('page', '1'))),
            'wallet' => $this->m360->wallet($member),
            'compliance' => $this->m360->compliance($member),
            'risk' => $this->m360->risk($member),
            'notes' => $this->m360->notes($member),
            'activity' => $this->m360->activity($member),
            default => $this->m360->summary($member),
        };

        return Inertia::render('admin/member-360', [
            'member' => $this->m360->header($member),
            'tabs' => $tabs,
            'tab' => $tab,
            'data' => $data,
            'canSeeGenealogy' => Gate::allows('members.view'),
        ]);
    }

    public function storeNote(Request $request, Member $member): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:3', 'max:2000'], 'pinned' => ['boolean']]);

        try {
            $this->m360->addNote($member, (string) $data['body'], (bool) ($data['pinned'] ?? false), $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['body' => $e->getMessage()]);
        }

        return back()->with('status', 'Note added.');
    }

    public function pinNote(Request $request, Member $member, MemberNote $note): RedirectResponse
    {
        abort_unless($note->member_id === $member->id, 404);
        $data = $request->validate(['pinned' => ['required', Rule::in([true, false, 0, 1, '0', '1'])]]);
        $this->m360->pin($note, (bool) $data['pinned'], $this->user($request));

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
