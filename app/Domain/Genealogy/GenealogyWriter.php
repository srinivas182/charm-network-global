<?php

declare(strict_types=1);

namespace App\Domain\Genealogy;

use Illuminate\Support\Facades\DB;

/**
 * Write side of the closure table. Callers must run inside a transaction.
 */
final class GenealogyWriter
{
    /** Add a new member under a sponsor (or as the root when $sponsorId is null). */
    public function attach(int $memberId, ?int $sponsorId): void
    {
        DB::table('genealogy_closure')->insert(['ancestor_id' => $memberId, 'descendant_id' => $memberId, 'depth' => 0]);

        if ($sponsorId === null) {
            return;
        }

        DB::statement(
            'insert into genealogy_closure (ancestor_id, descendant_id, depth)
             select ancestor_id, ?, depth + 1 from genealogy_closure where descendant_id = ?',
            [$memberId, $sponsorId],
        );
    }

    /**
     * Move a member and their whole subtree under a new sponsor.
     * Removes every link between the subtree and its old ancestors, then links
     * the subtree to the new sponsor's ancestors. Links inside the subtree stay.
     */
    public function move(int $memberId, int $newSponsorId): void
    {
        $subtree = DB::table('genealogy_closure')->where('ancestor_id', $memberId)->pluck('descendant_id')->all();

        DB::table('genealogy_closure')
            ->whereIn('descendant_id', $subtree)
            ->whereNotIn('ancestor_id', $subtree)
            ->delete();

        DB::statement(
            'insert into genealogy_closure (ancestor_id, descendant_id, depth)
             select up.ancestor_id, sub.descendant_id, up.depth + sub.depth + 1
             from genealogy_closure up
             cross join genealogy_closure sub
             where up.descendant_id = ? and sub.ancestor_id = ?',
            [$newSponsorId, $memberId],
        );
    }
}
