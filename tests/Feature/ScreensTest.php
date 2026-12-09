<?php

use App\Http\Controllers\ScreenController;
use App\Models\User;
use Database\Seeders\CompPlanSeeder;
use Inertia\Testing\AssertableInertia as Assert;

it('shows every member screen to a signed-in member', function (string $slug) {
    $this->actingAs(User::factory()->create())
        ->get('/'.$slug)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('screen-placeholder')->where('screen.code', ScreenController::MEMBER_SCREENS[$slug]['code']));
})->with(array_keys(ScreenController::MEMBER_SCREENS));

it('sends guests to the login page', function () {
    $this->get('/wallet')->assertRedirect('/login');
    $this->get('/admin')->assertRedirect('/login');
});

it('keeps members out of the Super Admin area', function () {
    $this->actingAs(User::factory()->create())->get('/admin/members')->assertForbidden();
});

it('lets a Super Admin open every admin screen', function (string $slug) {
    config(['cng.bootstrap_admins' => ['owner@cng.test']]);
    $this->seed(CompPlanSeeder::class);

    $this->actingAs(User::factory()->create(['email' => 'Owner@CNG.test']))
        ->get('/admin'.($slug === '' ? '' : '/'.$slug))
        ->assertOk();
})->with(array_keys(ScreenController::ADMIN_SCREENS));

it('shows the live comp plan on A10', function () {
    config(['cng.bootstrap_admins' => ['owner@cng.test']]);
    $this->seed(CompPlanSeeder::class);

    $this->actingAs(User::factory()->create(['email' => 'owner@cng.test']))
        ->get('/admin/comp-plan')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/comp-plan')
            ->where('versions.0.version', 'v30')
            ->where('versions.0.settings.books.level_cents.0', 13333));
});

it('tells the front end whether the user is an admin', function () {
    config(['cng.bootstrap_admins' => ['owner@cng.test']]);

    $this->actingAs(User::factory()->create(['email' => 'owner@cng.test']))
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('auth.isAdmin', true));
});
