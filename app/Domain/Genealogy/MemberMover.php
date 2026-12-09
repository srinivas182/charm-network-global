<?php

declare(strict_types=1);

namespace App\Domain\Genealogy;

use App\Domain\Members\Member;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Owner-only tool (A3): move a member and their downline under a new sponsor.
 * Applies to future commissions only; nothing already earned changes.
 */
final class MemberMover
{
    public function __construct(
        private readonly GenealogyRepository $genealogy,
        private readonly GenealogyWriter $writer,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * What a move would do, shown to the Owner before confirming.
     *
     * @return array{member_id: int, from_sponsor_id: int|null, to_sponsor_id: int, members_moving: int}
     */
    public function preview(Member $member, Member $newSponsor): array
    {
        $this->assertAllowed($member, $newSponsor);

        return [
            'member_id' => $member->id,
            'from_sponsor_id' => $member->sponsor_id,
            'to_sponsor_id' => $newSponsor->id,
            'members_moving' => $this->genealogy->downlineSize($member->id) + 1,
        ];
    }

    public function move(Member $member, Member $newSponsor, string $reason, User $actor): void
    {
        $preview = $this->preview($member, $newSponsor);

        if (trim($reason) === '') {
            throw new InvalidArgumentException('A reason is required to move a member.');
        }

        DB::transaction(function () use ($member, $newSponsor, $reason, $actor, $preview): void {
            Member::query()->whereKey($member->id)->lockForUpdate()->first();

            $this->writer->move($member->id, $newSponsor->id);
            $member->forceFill(['sponsor_id' => $newSponsor->id])->save();

            $this->audit->record('genealogy.member_moved', $member, $reason, $preview, $actor);
        });
    }

    private function assertAllowed(Member $member, Member $newSponsor): void
    {
        if ($member->isRoot()) {
            throw new InvalidArgumentException('The root member cannot be moved.');
        }

        if ($member->sponsor_id === $newSponsor->id) {
            throw new InvalidArgumentException('The member is already under this sponsor.');
        }

        if ($this->genealogy->isInDownline($member->id, $newSponsor->id)) {
            throw new InvalidArgumentException('A member cannot be moved under themselves or their own downline.');
        }

        if (! $newSponsor->canSponsor()) {
            throw new InvalidArgumentException('The new sponsor is forfeited or cancelled.');
        }
    }
}
