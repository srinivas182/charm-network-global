<?php

use App\Domain\Integrations\IntegrationCatalog;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    $this->jane = makeMember(user: ['name' => 'Jane Member'], username: 'jane');
});

it('shows the sponsor on their ID link and remembers it', function () {
    $this->get('/'.$this->jane->id)
        ->assertOk()
        ->assertCookie('cng_sponsor', (string) $this->jane->id, encrypted: false)
        ->assertInertia(fn (Assert $page) => $page->component('site/page')->where('sponsor.name', 'Jane Member')->where('sponsor.viaLink', true));
});

it('works with the friendly link name', function () {
    $this->get('/jane')->assertOk()->assertInertia(fn (Assert $page) => $page->where('sponsor.id', $this->jane->id));
    $this->get('/JANE')->assertNotFound(); // links are lowercase
});

it('remembers the latest link a visitor opened (last click wins, Sprint 25a)', function () {
    $other = makeMember(username: 'bob-smith');

    $this->withUnencryptedCookie('cng_sponsor', (string) $this->jane->id)
        ->get('/bob-smith')
        ->assertInertia(fn (Assert $page) => $page->where('sponsor.id', $other->id))
        ->assertPlainCookie('cng_sponsor', (string) $other->id);

    // Back on the home page, the latest link is the sponsor.
    $this->withUnencryptedCookie('cng_sponsor', (string) $other->id)->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('sponsor.id', $other->id));
});

it('gives the Shopify theme a script where the latest member link wins', function () {
    $script = IntegrationCatalog::shopifyScript();

    expect($script)->toContain('last click wins')->toContain('(!saved || decodeURIComponent(saved[1]) !== ref)')->toContain('cng_ref');
});

it('shows signed-in staff and members the website of the link they opened, not their first link (test observation)', function () {
    $other = makeMember(username: 'bob-smith');

    $this->actingAs(owner())->withUnencryptedCookie('cng_sponsor', (string) $this->jane->id)
        ->get('/bob-smith')
        ->assertInertia(fn (Assert $page) => $page->where('sponsor.id', $other->id));
});

it('sends unknown links to the home page, which uses the root member', function () {
    $this->get('/99999')->assertRedirect('/');
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('sponsor.id', 3333)->where('sponsor.viaLink', false));
});

it('falls back to root when the remembered sponsor is forfeited', function () {
    $this->jane->forceFill(['status' => 'forfeited'])->save();

    $this->withUnencryptedCookie('cng_sponsor', (string) $this->jane->id)->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('sponsor.id', 3333));
});

it('never lets a sponsor link hide a real page', function () {
    $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/login'));
    $this->get('/health')->assertOk();
});

it('reads prices from the live comp plan', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('prices.books_cents', 19999)->where('prices.lump_sum_cents', 17998));
});
