<?php

use App\Http\Controllers\LandingController;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
});

it('lets a visitor without a link find their sponsor by ID or link name, showing only first name and initial', function () {
    $jane = makeMember(user: ['name' => 'Jane Doe'], username: 'jane');

    $this->get('/join')->assertInertia(fn (Assert $p) => $p->where('sponsor.isRoot', true)->where('sponsor.viaLink', false));

    $this->getJson('/join/sponsor-lookup?ref=jane')->assertJson(['sponsor' => ['id' => $jane->id, 'name' => 'Jane D.']]);
    $this->getJson('/join/sponsor-lookup?ref='.$jane->id)->assertJson(['sponsor' => ['id' => $jane->id]]);
    $this->getJson('/join/sponsor-lookup?ref=nobody')->assertJson(['sponsor' => null]);
    $this->getJson('/join/sponsor-lookup?ref=3333')->assertJson(['sponsor' => null]); // root is the default, not a pick

    $this->post('/join/sponsor', ['ref' => (string) $jane->id])->assertRedirect('/join')->assertPlainCookie(LandingController::COOKIE, (string) $jane->id);
});

it('keeps the first link: a visitor who came through a member link cannot switch sponsor', function () {
    $jane = makeMember(username: 'jane');
    $bob = makeMember(username: 'bobby');

    $this->withUnencryptedCookie(LandingController::COOKIE, (string) $jane->id)->get('/join')
        ->assertInertia(fn (Assert $p) => $p->where('sponsor.id', $jane->id)->where('sponsor.viaLink', true));
    $this->withUnencryptedCookie(LandingController::COOKIE, (string) $jane->id)->post('/join/sponsor', ['ref' => 'bobby'])->assertSessionHasErrors('ref');
});

it('limits how fast sponsors can be looked up', function () {
    foreach (range(1, 15) as $i) {
        $this->getJson('/join/sponsor-lookup?ref=x'.$i)->assertOk();
    }
    $this->getJson('/join/sponsor-lookup?ref=again')->assertStatus(429);
});
