<?php

use App\Domain\Members\Member;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    $this->me = makeMember(user: ['name' => 'Me Member']);
    $this->l1 = makeMember($this->me, ['name' => 'Alice Direct']);
    $this->l2 = makeMember($this->l1, ['name' => 'Bob Second']);
    $this->stranger = makeMember(user: ['name' => 'Stranger Danger']);
    $this->l2->forceFill(['status' => Member::STATUS_DORMANT])->save();
});

it('shows my team by level with status counts', function () {
    $this->actingAs($this->me->user)->get('/team')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('team')
        ->where('me.id', $this->me->id)
        ->where('levels.1.pending', 1)
        ->where('levels.2.dormant', 1)
        ->has('children', 1)
        ->where('children.0.teamSize', 1)
        ->where('list.items.0.name', 'Alice Direct'));
});

it('filters the list to members who need help', function () {
    $this->actingAs($this->me->user)->get('/team?level=2&needs_help=1')
        ->assertInertia(fn (Assert $page) => $page->where('list.total', 1)->where('list.items.0.id', $this->l2->id));
});

it('expands the tree one level at a time, only inside my downline', function () {
    $this->actingAs($this->me->user);

    $this->getJson("/team/{$this->l1->id}/children")->assertOk()->assertJsonPath('children.0.id', $this->l2->id);
    $this->getJson("/team/{$this->stranger->id}/children")->assertNotFound();
    $this->getJson('/team/3333')->assertNotFound();
});

it('never shows contact details to other members', function () {
    $this->actingAs($this->me->user)->getJson("/team/{$this->l1->id}")
        ->assertOk()
        ->assertJsonMissingPath('member.email')
        ->assertJsonMissingPath('member.phone');
});

it('searches my downline', function () {
    $this->actingAs($this->me->user)->getJson('/team/search?q=bob')->assertJsonPath('results.0.id', $this->l2->id);
    $this->actingAs($this->me->user)->getJson('/team/search?q=stranger')->assertJsonCount(0, 'results');
});

it('lets staff search members by ID, name, email or phone', function () {
    $this->me->user->forceFill(['phone_e164' => '+15550507777'])->save();
    $this->actingAs(staff('support'));

    $this->get('/admin/members?q=alice')->assertInertia(fn (Assert $page) => $page->where('members.total', 1));
    $this->get('/admin/members?q='.$this->me->id)->assertInertia(fn (Assert $page) => $page->where('members.items.0.id', $this->me->id));
    $this->get('/admin/members?q=555-050-7777')->assertInertia(fn (Assert $page) => $page->where('members.items.0.id', $this->me->id));
    $this->get('/admin/members?status=dormant')->assertInertia(fn (Assert $page) => $page->where('members.total', 1));
    $this->get('/admin/members?member='.$this->me->id)->assertInertia(fn (Assert $page) => $page
        ->where('selected.levels.1', 1)
        ->where('selected.sponsor.id', 3333)
        ->where('selected.email', $this->me->user->email)); // support may edit contact details, so sees it in full
});

it('shows any member tree and upline on A3', function () {
    $this->actingAs(staff('support'))->get('/admin/genealogy?member='.$this->l2->id)
        ->assertInertia(fn (Assert $page) => $page->component('admin/genealogy')
            ->where('upline.0.id', $this->l1->id)
            ->where('upline.2.id', 3333)
            ->where('canMove', false));
});

it('reports the level of the selected team member and the team size on A3', function () {
    $this->actingAs($this->me->user)->getJson("/team/{$this->l2->id}")->assertJsonPath('member.depth', 2);

    $this->actingAs(staff('support'))->get('/admin/genealogy?member='.$this->me->id)
        ->assertInertia(fn (Assert $page) => $page->where('member.teamSize', 2));
});
