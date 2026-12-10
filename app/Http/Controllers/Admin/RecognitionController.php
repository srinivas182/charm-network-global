<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Recognition\Badges;
use App\Domain\Recognition\Recognition;
use App\Domain\Recognition\RecognitionSettings;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** A21 · Recognition: which badges members earn, and whether the company wall is on. */
final class RecognitionController
{
    public function index(RecognitionSettings $settings, Recognition $recognition): Response
    {
        $counts = DB::table('member_badges')->selectRaw("CASE WHEN badge LIKE 'academy:%' THEN 'academy' ELSE badge END as k, COUNT(*) as n, SUM(CASE WHEN earned_at >= ? THEN 1 ELSE 0 END) as recent", [now()->subDays(30)])
            ->groupBy('k')->get()->keyBy('k');

        return Inertia::render('admin/recognition', [
            'badges' => collect(Badges::CATALOG)->map(fn (array $b, string $k): array => ['key' => $k, 'label' => $b[0], 'description' => $b[2],
                'total' => (int) ($counts[$k]->n ?? 0), 'recent' => (int) ($counts[$k]->recent ?? 0)])->values()->all(),
            'settings' => $settings->get(),
            'optedIn' => DB::table('members')->where('show_on_wall', true)->count(),
            'wall' => $recognition->wall('en', 12) ?? [],
        ]);
    }

    public function settings(Request $request, RecognitionSettings $settings): RedirectResponse
    {
        $data = $request->validate(['company_wall' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $settings->save((bool) $data['company_wall'], (string) $data['reason'], $user);

        return back()->with('status', 'Settings saved.');
    }
}
