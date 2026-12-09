<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Members\Member;
use App\Models\User;
use Illuminate\Http\Request;

trait CurrentMember
{
    private function member(Request $request): Member
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->member !== null, 403);

        return $user->member->setRelation('user', $user);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
