<?php

use App\Domain\Admin\PlatformInstaller;
use App\Domain\Admin\StaffRole;
use App\Domain\Commerce\Address;
use App\Domain\Commerce\Autoship;
use App\Domain\Commerce\BooksCheckout;
use App\Domain\Commerce\CardDetails;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\CompPlan\CompPlan;
use App\Domain\CompPlan\PlanRulesAmender;
use App\Domain\Members\Member;
use App\Domain\Members\MemberRegistrar;
use App\Domain\Security\LogSmsVerifier;
use App\Domain\Security\TwoFactorService;
use App\Domain\Shopify\ShopifyOrder;
use App\Domain\Shopify\ShopifyOrderSync;
use App\Models\User;
use Database\Seeders\CompPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // No test reaches a real outside service: anything not faked fails at once (Sprint 25h).
    ->beforeEach(fn () => Http::preventStrayRequests())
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
    // A different test card per member: one card shared across a sponsor line is a fraud signal (Sprint 14).
    $card = new CardDetails($token, 'visa', str_pad((string) ($member->id % 10000), 4, '0', STR_PAD_LEFT), '12/30');

    [, $result] = app(BooksCheckout::class)->buy($member, $address, $card, (string) Str::uuid());
    expect($result->approved())->toBeTrue();

    $member->refresh();

    if ($autoship) {
        app(Autoship::class)->start($member, $address, $member->defaultPaymentMethod(), $member->openCycle()->ends_on);
    }

    return $member->refresh();
}

/** A sponsor line under root: [0] is the top, the last is the newest. Each member is active on auto-ship. */
function sponsorLine(int $count): array
{
    $line = [];
    $sponsor = null;

    for ($i = 0; $i < $count; $i++) {
        $sponsor = activeMember($sponsor);
        $line[] = $sponsor;
    }

    return $line;
}

/** Changes plan rules from now on (a new plan version, as A10 does). */
function setPlanRules(array $rules): void
{
    try {
        app(PlanRulesAmender::class)->amend($rules, now()->toImmutable()->addSecond(), 'test', owner());
    } catch (InvalidArgumentException) {
        return; // already the rule in force
    }
    test()->travel(2)->seconds();
}

/** A paid Shopify clothing order for a member (their own purchase, matched by email). */
function wearOrder(Member $member, string $amount): ShopifyOrder
{
    static $id = 700000;
    $id++;

    return app(ShopifyOrderSync::class)->apply([
        'id' => $id, 'name' => '#'.$id, 'email' => $member->user->email, 'financial_status' => 'paid',
        'created_at' => now()->toIso8601String(), 'current_subtotal_price' => $amount,
    ]);
}

/** Commission lines a source order produced, as [member id => net cents] for paid lines. */
function paidBy(string $sourceType, int $sourceId): array
{
    return CommissionEntry::query()
        ->where(['source_type' => $sourceType, 'source_id' => $sourceId])
        ->whereIn('kind', ['books', 'clothing'])->orderBy('level')
        ->pluck('net_cents', 'member_id')->all();
}

/** Join steps 1–3 (Sprint 2); lands on step 4, Books. */
function joinToStepFour(string $plan = 'instalments', string $phone = '+15550401111'): void
{
    test()->post('/join', ['name' => 'Ana Buyer', 'email' => 'ana@example.com', 'password' => 'correct horse battery staple 1', 'password_confirmation' => 'correct horse battery staple 1']);
    test()->post('/join/phone/send', ['phone' => $phone]);
    test()->post('/join/phone/verify', ['code' => app(LogSmsVerifier::class)->lastCode($phone)]);
    test()->post('/join/plan', ['annual_plan' => $plan, 'distributor_agreement' => true, 'cancellation_right' => true, 'income_disclosure' => true, 'age_18' => true])->assertRedirect('/join/books');
}

function joinPayment(array $overrides = []): array
{
    return array_replace_recursive([
        'ship_to' => shipToUs(['name' => 'Ana Buyer']),
        'card' => ['token' => 'fake-ok', 'brand' => 'visa', 'last4' => '4242', 'expiry' => '09/31'],
        'autoship' => true,
        'autoship_terms' => true,
        'certify_retail_customer' => true,
        'checkout_key' => (string) Str::uuid(),
    ], $overrides);
}
