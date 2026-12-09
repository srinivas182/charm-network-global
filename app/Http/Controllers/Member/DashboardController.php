<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Genealogy\GenealogyRepository;
use App\Http\Presenters\MemberStatusPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D3 · Dashboard (active) and D4 · Dashboard (dormant). Money cards arrive with the
 * commission engine in Week 3.
 */
final class DashboardController
{
    use CurrentMember;

    public function __invoke(Request $request, MemberStatusPresenter $status, GenealogyRepository $genealogy): Response
    {
        $member = $this->member($request);

        return Inertia::render('dashboard', [
            'me' => $status->present($member),
            'team' => $genealogy->levelStatusCounts($member->id, 5),
        ]);
    }
}
