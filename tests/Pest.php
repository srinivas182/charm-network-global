<?php

use App\Domain\Admin\PlatformInstaller;
use App\Domain\Admin\StaffRole;
use App\Domain\CompPlan\CompPlan;
use App\Domain\Members\Member;
use App\Domain\Members\MemberRegistrar;
use App\Models\User;
use Database\Seeders\CompPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Performance');

/** The client's v30 plan, loaded straight from the seed file (no database needed). */
function v30Plan(): CompPlan
{
    return new CompPlan('v30', require __DIR__.'/../database/data/comp_plan_v30.php');
}

/** Comp plan v30, staff roles and root member 3333 (owned by the Owner user). */
function installPlatform(): Member
{
    (new CompPlanSeeder)->run();

    $root = app(PlatformInstaller::class)->installRoot('William Isaac Mills', 'owner@cng.test', '+15550103333', 3333);
    $root->user->forceFill(['phone_verified_at' => now()])->save();

    return $root;
}

function owner(): User
{
    return User::query()->where('email', 'owner@cng.test')->firstOrFail();
}

/** A member placed under $sponsor (root when null). */
function makeMember(?Member $sponsor = null, array $user = [], ?string $username = null): Member
{
    $sponsor ??= Member::query()->findOrFail(3333);

    return app(MemberRegistrar::class)->register(User::factory()->create($user), $sponsor, $username);
}

/** A staff user with a verified phone and the given role. */
function staff(string $role = 'support', array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->forceFill([
        'staff_role_id' => StaffRole::query()->where('slug', $role)->value('id'),
        'phone_e164' => $attributes['phone_e164'] ?? '+1555020'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
        'phone_verified_at' => now(),
    ])->save();

    return $user->fresh() ?? $user;
}
