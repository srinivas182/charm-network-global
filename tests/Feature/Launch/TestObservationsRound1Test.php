<?php

use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
});

it('shows the full member email in A2 to staff who look after contact details, masked for others', function () {
    makeMember(user: ['email' => 'muskan@example.com']);

    $this->actingAs(owner())->get('/admin/members?q=muskan')
        ->assertInertia(fn (Assert $p) => $p->where('members.items.0.email', 'muskan@example.com'));
    $this->actingAs(staff('support'))->get('/admin/members?q=muskan')
        ->assertInertia(fn (Assert $p) => $p->where('members.items.0.email', 'muskan@example.com'));
    $this->actingAs(staff('finance'))->get('/admin/members?q=muskan')
        ->assertInertia(fn (Assert $p) => $p->where('members.items.0.email', 'm•••@example.com'));
});

it('passes the root member ID to the join form so "Remove sponsor" can choose it', function () {
    $this->get('/join')->assertInertia(fn (Assert $p) => $p->where('sponsor.rootId', 3333)->where('sponsor.isRoot', true));
});

it('has Spanish for the whole admin menu, so the menu never mixes languages', function () {
    $nav = (string) file_get_contents(resource_path('js/lib/navigation.ts'));
    preg_match_all("/title:\\s*'([^']+)'/", $nav, $m);
    $es = json_decode((string) file_get_contents(lang_path('es.json')), true);

    expect(array_values(array_diff(array_unique($m[1]), array_keys($es))))->toBe([]);
});
