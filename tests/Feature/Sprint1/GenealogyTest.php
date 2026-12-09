<?php

use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Genealogy\MemberMover;
use App\Domain\Members\Member;
use App\Domain\Security\LogSmsVerifier;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->root = installPlatform());

/** Rebuild the closure table from sponsor_id and compare: proves every write kept it consistent. */
function assertClosureConsistent(): void
{
    $expected = [];
    foreach (Member::query()->get(['id', 'sponsor_id']) as $m) {
        $depth = 0;
        $cursor = $m;
        while ($cursor !== null) {
            $expected[] = "{$cursor->id}>{$m->id}@{$depth}";
            $cursor = $cursor->sponsor_id === null ? null : Member::query()->find($cursor->sponsor_id);
            $depth++;
        }
    }
    $actual = DB::table('genealogy_closure')->get()->map(fn ($r) => "{$r->ancestor_id}>{$r->descendant_id}@{$r->depth}")->all();
    sort($expected);
    sort($actual);

    expect($actual)->toBe($expected);
}

it('gives the root ID 3333 and counts new IDs up from there', function () {
    $a = makeMember();
    $b = makeMember($a);

    expect($this->root->id)->toBe(3333)->and($a->id)->toBe(3334)->and($b->id)->toBe(3335)
        ->and($a->sponsor_id)->toBe(3333)->and($b->sponsor_id)->toBe(3334);
});

it('returns uplines nearest first with their depth', function () {
    $l1 = makeMember();
    $l2 = makeMember($l1);
    $l3 = makeMember($l2);

    $uplines = app(GenealogyRepository::class)->uplines($l3->id);

    expect($uplines->pluck('id')->all())->toBe([$l2->id, $l1->id, 3333])
        ->and($uplines->pluck('depth')->all())->toBe([1, 2, 3])
        ->and(app(GenealogyRepository::class)->uplines($l3->id, 2)->pluck('id')->all())->toBe([$l2->id, $l1->id]);

    assertClosureConsistent();
});

it('counts members per level with unlimited width', function () {
    $a = makeMember();
    makeMember();
    makeMember();
    makeMember($a);
    makeMember($a);

    expect(app(GenealogyRepository::class)->levelCounts(3333))->toBe([1 => 3, 2 => 2, 3 => 0, 4 => 0, 5 => 0]);
});

it('moves a member with their whole team and audits it', function () {
    $a = makeMember();
    $b = makeMember();
    $a1 = makeMember($a);
    $a11 = makeMember($a1);

    app(MemberMover::class)->move($a1->fresh(), $b, 'Placed under the wrong sponsor at sign-up', owner());

    expect($a1->fresh()->sponsor_id)->toBe($b->id)
        ->and(app(GenealogyRepository::class)->uplines($a11->id)->pluck('id')->all())->toBe([$a1->id, $b->id, 3333])
        ->and(AuditLog::query()->where('action', 'genealogy.member_moved')->value('reason'))->toBe('Placed under the wrong sponsor at sign-up');

    assertClosureConsistent();
});

it('refuses impossible moves', function (string $case) {
    $a = makeMember();
    $a1 = makeMember($a);
    $mover = app(MemberMover::class);

    match ($case) {
        'root' => $mover->move($this->root, $a, 'reason', owner()),
        'own downline' => $mover->move($a, $a1, 'reason', owner()),
        'same sponsor' => $mover->move($a1, $a, 'reason', owner()),
        'no reason' => $mover->move($a1, $this->root, ' ', owner()),
    };
})->with(['root', 'own downline', 'same sponsor', 'no reason'])->throws(InvalidArgumentException::class);

it('lets only the Owner move members, with an SMS code', function () {
    $a = makeMember();
    $b = makeMember();
    $a1 = makeMember($a);

    $this->actingAs(staff('finance'))->postJson('/admin/genealogy/move/preview', ['member_id' => $a1->id, 'new_sponsor_id' => $b->id])->assertForbidden();

    $this->actingAs(owner());
    $this->postJson('/admin/genealogy/move/preview', ['member_id' => $a1->id, 'new_sponsor_id' => $b->id])
        ->assertOk()->assertJsonPath('preview.members_moving', 1);

    $this->postJson('/admin/genealogy/move/code')->assertOk();
    $code = app(LogSmsVerifier::class)->lastCode('+15550103333');

    $this->post('/admin/genealogy/move', ['member_id' => $a1->id, 'new_sponsor_id' => $b->id, 'reason' => 'Wrong sponsor', 'code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/admin/genealogy/move', ['member_id' => $a1->id, 'new_sponsor_id' => $b->id, 'reason' => 'Wrong sponsor', 'code' => $code])->assertRedirect();

    expect($a1->fresh()->sponsor_id)->toBe($b->id);
});
