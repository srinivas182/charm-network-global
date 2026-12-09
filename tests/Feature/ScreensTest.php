<?php

use App\Http\Controllers\ScreenController;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->root = installPlatform());

it('shows every placeholder member screen to a signed-in member', function (string $slug) {
    $this->actingAs(makeMember()->user)
        ->get('/'.$slug)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('screen-placeholder')->where('screen.code', ScreenController::MEMBER_SCREENS[$slug]['code']));
})->with(array_keys(ScreenController::MEMBER_SCREENS));

it('sends guests to the login page', function () {
    $this->get('/wallet')->assertRedirect('/login');
    $this->get('/admin')->assertRedirect('/login');
});

it('keeps members out of the Super Admin area', function () {
    $this->actingAs(makeMember()->user)->get('/admin/members')->assertForbidden();
});

it('lets the Owner open every admin screen', function (string $slug) {
    $this->actingAs(owner())->get('/admin'.($slug === '' ? '' : '/'.$slug))->assertOk();
})->with([...array_keys(ScreenController::ADMIN_SCREENS), 'members', 'genealogy', 'staff']);

it('shows the live comp plan on A10', function () {
    $this->actingAs(owner())
        ->get('/admin/comp-plan')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/comp-plan')
            ->where('versions.0.version', 'v30')
            ->where('versions.0.settings.books.level_cents.0', 13333));
});

it('tells the front end the user role, capabilities and member link', function () {
    $this->actingAs(owner())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.isAdmin', true)
            ->where('auth.member.id', 3333)
            ->where('auth.capabilities', fn ($caps) => collect($caps)->contains('members.move')));
});

it('sends a staff user without a member record to the Super Admin area', function () {
    $this->actingAs(staff('support'))->get('/dashboard')->assertRedirect('/admin');
});
