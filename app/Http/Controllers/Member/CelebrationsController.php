<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Members\Member;
use App\Domain\Recognition\Badges;
use App\Domain\Recognition\Recognition;
use App\Domain\Recognition\RecognitionSettings;
use App\Domain\Recognition\TeamHealth;
use App\Domain\Team\TeamNotes;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** D19 · Celebrations (badges) and D20 · Team health (leader insights). */
final class CelebrationsController
{
    use CurrentMember;

    public function __construct(private readonly Recognition $recognition) {}

    public function index(Request $request): Response
    {
        $member = $this->member($request);
        $this->recognition->evaluate($member);
        $locale = app()->getLocale();
        $tab = in_array($request->query('tab'), ['mine', 'team', 'wall'], true) ? (string) $request->query('tab') : 'team';
        $wall = $tab === 'wall' ? $this->recognition->wall($locale) : null;
        $group = is_string($request->query('show')) && isset(Badges::GROUPS[$request->query('show')]) ? (string) $request->query('show') : null;

        return Inertia::render('celebrations', [
            'tab' => $tab,
            'mine' => $this->recognition->badges($member, $locale),
            'all' => array_map(fn (array $b): array => ['label' => __($b[0]), 'icon' => $b[1], 'description' => __($b[2])], Badges::CATALOG),
            'team' => $tab === 'team' ? $this->recognition->teamFeed($member, $locale, 60, 20, $group) : [],
            'show' => $group,
            'wall' => $wall,
            'wallEnabled' => app(RecognitionSettings::class)->get()['company_wall'],
            'showOnWall' => (bool) $member->getAttribute('show_on_wall'),
        ]);
    }

    public function wallChoice(Request $request, AuditLogger $audit): RedirectResponse
    {
        $member = $this->member($request);
        $data = $request->validate(['show' => ['required', 'boolean']]);
        $member->forceFill(['show_on_wall' => (bool) $data['show']])->save();
        $audit->record($data['show'] ? 'recognition.wall_opt_in' : 'recognition.wall_opt_out', $member, 'Member choice', [], $member->user);

        return back()->with('status', $data['show'] ? __('Your milestones will appear on the company wall.') : __('Your milestones are no longer on the company wall.'));
    }

    public function congrats(Request $request, Member $member, TeamNotes $notes): RedirectResponse
    {
        try {
            $notes->send($this->member($request), $member->loadMissing('user'), 'congrats');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['congrats' => $e->getMessage()]);
        }

        return back()->with('status', __('Congratulations sent to :name.', ['name' => $member->user->name]));
    }

    public function health(Request $request, TeamHealth $health): Response
    {
        $member = $this->member($request);
        $noted = DB::table('team_notes')->where('sender_member_id', $member->id)->where('created_at', '>=', now()->subDay())->pluck('recipient_member_id')->all();

        return Inertia::render('team-health', $health->for($member) + ['notedToday' => array_map('intval', $noted)]);
    }
}
