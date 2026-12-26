<?php

use App\Domain\Members\Member;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 28b · genealogy tree redesign: new-this-month and restart date on each card, and the sponsor
 * line from you to a selected member so the tree can open and highlight it.
 */

beforeEach(fn () => installPlatform());

it('shows new members this month and the restart date on tree cards', function () {
    $me = makeMember();
    $a = makeMember($me);
    makeMember($a);
    DB::table('members')->where('id', $a->id)->update(['status' => Member::STATUS_DORMANT, 'restart_deadline' => now()->addDays(10)->toDateString()]);

    $this->actingAs($me->user)->get('/team')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('children.0.id', $a->id)
        ->where('children.0.newThisMonth', 1)
        ->where('children.0.restartBy', now()->addDays(10)->toDateString()));
});

it('returns the sponsor line from you down to a selected member', function () {
    $me = makeMember();
    $a = makeMember($me);
    $b = makeMember($a);
    $c = makeMember($b);

    $this->actingAs($me->user)->getJson("/team/{$c->id}")->assertOk()
        ->assertJsonPath('member.depth', 3)
        ->assertJsonPath('path.0.id', $me->id)
        ->assertJsonPath('path.1.id', $a->id)
        ->assertJsonPath('path.2.id', $b->id)
        ->assertJsonCount(3, 'path');
});

it('keeps other people out of your sponsor line', function () {
    $me = makeMember();
    $stranger = makeMember();

    $this->actingAs($me->user)->getJson("/team/{$stranger->id}")->assertNotFound();
});
