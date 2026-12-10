<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Members\Member;
use App\Domain\Team\TeamActions;
use App\Domain\Team\TeamNotes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** D16 · Team follow-ups: who in your team needs a nudge, with one-tap notes through the platform. */
final class TeamFollowUpController
{
    use CurrentMember;

    public function index(Request $request, TeamActions $actions): Response
    {
        $member = $this->member($request);
        $first = strtok(trim($member->user->name), ' ');

        return Inertia::render('team-follow-ups', [
            'groups' => $actions->for($member),
            'templates' => array_map(fn (string $t): string => str_replace('{from}', (string) $first, $t), TeamNotes::templates()),
            'maxExtra' => (int) config('cng-team-notes.max_extra', 280),
        ]);
    }

    public function note(Request $request, Member $member, TeamNotes $notes): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(TeamNotes::templates()))],
            'extra' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $notes->send($this->member($request), $member, (string) $data['reason'], $data['extra'] ?? null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['note' => $e->getMessage()]);
        }

        return back()->with('status', __('Note sent to :name.', ['name' => $member->user->name]));
    }
}
