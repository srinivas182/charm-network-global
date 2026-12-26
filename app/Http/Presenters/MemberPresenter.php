<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Domain\Members\Member;
use App\Domain\Members\ProfilePhotos;

/** Shapes member data for the genealogy screens. Never includes contact details. */
final class MemberPresenter
{
    /**
     * @return array{id: int, name: string, username: string|null, status: string, sponsorId: int|null, joinedAt: string, teamSize: int|null, directs: int|null, depth: int|null, rank: int|null, photo: string|null, newThisMonth: int|null, restartBy: string|null}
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
            // Sprint 25f · clothing rank of the latest cycle and the published website photo.
            'rank' => isset($attributes['cp_rank']) ? (int) $attributes['cp_rank'] : null,
            // A profile picture (tester round 24 Dec) wins over the website photo.
            'photo' => ProfilePhotos::url($member->user_id, $attributes['card_avatar'] ?? null) ?? self::photo($member->id, $attributes['card_photo'] ?? null),
            // Sprint 28b · new in their team this month, and the restart deadline when dormant.
            'newThisMonth' => isset($attributes['card_new']) ? (int) $attributes['card_new'] : null,
            'restartBy' => $member->status === Member::STATUS_DORMANT ? $member->restart_deadline?->toDateString() : null,
        ];
    }

    private static function photo(int $memberId, mixed $path): ?string
    {
        if (! is_string($path) || preg_match('#^sites/'.$memberId.'/([A-Za-z0-9]{24}\.jpg)$#', $path, $m) !== 1) {
            return null;
        }

        return route('site.photo', ['member' => $memberId, 'file' => $m[1]], false);
    }
}
