<?php

use App\Domain\Sites\MemberSite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('gives the visual team tree photos from published websites, clothing rank and summary tiles (Sprint 25f)', function () {
    $me = activeMember();
    $published = makeMember($me);
    $draftOnly = makeMember($me);
    makeMember($published);

    $photo = 'sites/'.$published->id.'/'.str_repeat('a', 24).'.jpg';
    MemberSite::query()->create(['member_id' => $published->id, 'status' => 'published', 'draft' => [], 'live' => ['template' => 'classic'], 'draft_photo' => $photo, 'live_photo' => $photo]);
    MemberSite::query()->create(['member_id' => $draftOnly->id, 'status' => 'draft', 'draft' => [], 'draft_photo' => 'sites/'.$draftOnly->id.'/'.str_repeat('b', 24).'.jpg']);
    DB::table('member_cycles')->insert(['member_id' => $published->id, 'number' => 1, 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(30)->toDateString(), 'cp_rank' => 2, 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($me->user)->get('/team')->assertOk()->assertInertia(fn (Assert $p) => $p->component('team')
        ->where('summary.size', 3)->where('summary.newThisMonth', 3)->has('summary.volumeCents')
        ->where('children.0.id', $published->id)
        ->where('children.0.photo', "/site-photo/{$published->id}/".str_repeat('a', 24).'.jpg')
        ->where('children.0.rank', 2)
        ->where('children.1.photo', null) // a draft photo is never shown to the upline
        ->where('children.1.rank', null));

    $this->getJson("/team/{$published->id}")->assertJsonPath('member.rank', 2)->assertJsonPath('member.photo', "/site-photo/{$published->id}/".str_repeat('a', 24).'.jpg');
});

it('never puts earnings on the tree cards', function () {
    $me = activeMember();
    makeMember($me);

    $this->actingAs($me->user)->getJson("/team/{$me->id}/children")->assertOk()
        ->assertJsonStructure(['children' => [['id', 'name', 'status', 'rank', 'photo', 'teamSize', 'directs']]])
        ->assertJsonMissingPath('children.0.earnedCents')
        ->assertJsonMissingPath('children.0.email');
});
