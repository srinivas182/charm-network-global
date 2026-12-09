<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Domain\Members\Member;

/** Shapes member data for the genealogy screens. Never includes contact details. */
final class MemberPresenter
{
    /**
     * @return array{id: int, name: string, username: string|null, status: string, sponsorId: int|null, joinedAt: string, teamSize: int|null, directs: int|null, depth: int|null}
     */
    public static function node(Member $member): array
    {
        $attributes = $member->getAttributes();

        return [
            'id' => $member->id,
            'name' => $member->user->name,
            'username' => $member->username,
            'status' => $member->status,
            'sponsorId' => $member->sponsor_id,
            'joinedAt' => $member->joined_at->toDateString(),
            'teamSize' => isset($attributes['team_size']) ? (int) $attributes['team_size'] : null,
            'directs' => isset($attributes['directs_count']) ? (int) $attributes['directs_count'] : null,
            'depth' => isset($attributes['depth']) ? (int) $attributes['depth'] : null,
        ];
    }
}
