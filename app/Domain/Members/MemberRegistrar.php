<?php

declare(strict_types=1);

namespace App\Domain\Members;

use App\Domain\Genealogy\GenealogyWriter;
use App\Jobs\SyncShopifyCustomer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates a member and places them directly under their sponsor (checklist 1.1b).
 */
final class MemberRegistrar
{
    public function __construct(private readonly GenealogyWriter $genealogy) {}

    public function register(User $user, Member $sponsor, ?string $username = null, ?string $annualPlan = null): Member
    {
        if (! $sponsor->canSponsor()) {
            throw new InvalidArgumentException('This sponsor can no longer place new members.');
        }

        return DB::transaction(function () use ($user, $sponsor, $username, $annualPlan): Member {
            $member = Member::create([
                'user_id' => $user->id,
                'sponsor_id' => $sponsor->id,
                'username' => $username === null ? null : UsernamePolicy::normalise($username),
                'status' => Member::STATUS_PENDING,
                'annual_plan' => $annualPlan,
                'joined_at' => now(),
            ]);

            $this->genealogy->attach($member->id, $sponsor->id);

            // Sprint 25h · the new member also becomes a customer in the Shopify store.
            SyncShopifyCustomer::dispatch($member->id)->afterCommit();

            return $member;
        });
    }

    /** Create the root member with a fixed ID (one-time platform setup). */
    public function registerRoot(User $user, int $rootId): Member
    {
        return DB::transaction(function () use ($user, $rootId): Member {
            $member = new Member([
                'user_id' => $user->id,
                'sponsor_id' => null,
                'status' => Member::STATUS_ACTIVE,
                'joined_at' => now(),
                'activated_at' => now(),
            ]);
            $member->id = $rootId;
            $member->save();

            $this->genealogy->attach($member->id, null);

            return $member;
        });
    }
}
