<?php

use App\Domain\Admin\PlatformInstaller;
use App\Domain\Admin\StaffRole;
use App\Domain\Commerce\Address;
use App\Domain\Commerce\Autoship;
use App\Domain\Commerce\BooksCheckout;
use App\Domain\Commerce\CardDetails;
use App\Domain\CompPlan\CompPlan;
use App\Domain\Members\Member;
use App\Domain\Members\MemberRegistrar;
use App\Domain\Security\LogSmsVerifier;
use App\Domain\Security\TwoFactorService;
use App\Models\User;
use Database\Seeders\CompPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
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

/** Sends a confirmation SMS to the user (log driver) and returns the code. */
function smsCodeFor(User $user): string
{
    Cache::flush(); // clear the resend limit so a fresh code is sent
    app(TwoFactorService::class)->send((string) $user->phone_e164);

    return (string) app(LogSmsVerifier::class)->lastCode((string) $user->phone_e164);
}

/** A US shipping address as the forms send it. */
function shipToUs(array $overrides = []): array
{
    return array_merge(['name' => 'Jane Doe', 'line1' => '1 Main St', 'line2' => '', 'city' => 'Miami', 'region' => 'FL', 'postal_code' => '33101', 'country' => 'US', 'phone' => '+15550000000'], $overrides);
}

/**
 * An active member who has paid their first Books Package (cycle 1 open), optionally on
 * auto-ship, using the test payment stand-in. $vault "fake-ok" or "vault-decline" decides
 * whether later charges to the saved card are approved.
 */
function activeMember(?Member $sponsor = null, bool $autoship = true, string $token = 'fake-ok', array $user = []): Member
{
    $member = makeMember($sponsor, $user);
    $member->loadMissing('user');
    $member->user->forceFill(['phone_e164' => '+1555060'.str_pad((string) $member->id, 4, '0', STR_PAD_LEFT), 'phone_verified_at' => now()])->save();
    $address = Address::fromArray(shipToUs());
    $card = new CardDetails($token, 'visa', '1111', '12/30');

    [, $result] = app(BooksCheckout::class)->buy($member, $address, $card, (string) Str::uuid());
    expect($result->approved())->toBeTrue();

    $member->refresh();

    if ($autoship) {
        app(Autoship::class)->start($member, $address, $member->defaultPaymentMethod(), $member->openCycle()->ends_on);
    }

    return $member->refresh();
}
