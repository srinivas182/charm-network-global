<?php

declare(strict_types=1);

namespace App\Domain\Members;

/**
 * Turns a link reference ("3417" or "jane") into the sponsor a new member is placed under.
 * Unknown, forfeited or cancelled references quietly fall back to the root member (3333).
 */
final class SponsorResolver
{
    public function __construct(private readonly int $rootMemberId) {}

    public function find(?string $ref): ?Member
    {
        $ref = $ref === null ? '' : strtolower(trim($ref));

        if ($ref === '') {
            return null;
        }

        $member = ctype_digit($ref)
            ? Member::query()->find((int) $ref)
            : Member::query()->where('username', $ref)->first();

        return $member !== null && $member->canSponsor() ? $member : null;
    }

    public function resolveOrRoot(?string $ref): Member
    {
        return $this->find($ref) ?? $this->root();
    }

    public function root(): Member
    {
        return Member::query()->findOrFail($this->rootMemberId);
    }
}
