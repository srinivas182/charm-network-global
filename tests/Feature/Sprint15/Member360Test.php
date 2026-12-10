<?php

use App\Domain\Members\Member360;
use App\Domain\Members\MemberNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('loads every tab for the owner with the member\'s real data', function () {
    [$top, $down] = sponsorLine(2);

    foreach (Member360::TABS as $tab) {
        $this->actingAs(owner())->get("/admin/members/{$top->id}?tab={$tab}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('admin/member-360')->where('tab', $tab)->where('member.id', $top->id));
    }

    $this->actingAs(owner())->get("/admin/members/{$top->id}?tab=commissions")
        ->assertInertia(fn ($p) => $p->where('data.total', DB::table('commission_entries')->where('member_id', $top->id)->count())
            ->where('data.entries.0.detail', fn ($d) => is_string($d) && $d !== ''));
    $this->actingAs(owner())->get("/admin/members/{$down->id}?tab=orders")
        ->assertInertia(fn ($p) => $p->has('data.orders', 1)->where('data.subscription.status', 'active'));
    $this->actingAs(owner())->get("/admin/members/{$top->id}?tab=wallet")
        ->assertInertia(fn ($p) => $p->has('data.blockers'));
});

it('shows each staff member only the tabs their role allows', function () {
    $m = activeMember();

    $this->actingAs(staff('support'))->get("/admin/members/{$m->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('tabs', fn ($tabs) => collect($tabs)->contains('commissions') && ! collect($tabs)->contains('risk') && ! collect($tabs)->contains('compliance') && ! collect($tabs)->contains('activity') && collect($tabs)->contains('notes')));
    $this->actingAs(staff('support'))->get("/admin/members/{$m->id}?tab=risk")
        ->assertInertia(fn ($p) => $p->where('tab', 'summary')); // falls back, no risk data

    $this->actingAs(staff('finance'))->get("/admin/members/{$m->id}?tab=wallet")->assertInertia(fn ($p) => $p->where('tab', 'wallet'));
    $this->actingAs(staff('compliance'))->get("/admin/members/{$m->id}?tab=compliance")->assertInertia(fn ($p) => $p->where('tab', 'compliance'));
    $this->actingAs(staff('compliance'))->get("/admin/members/{$m->id}?tab=commissions")->assertInertia(fn ($p) => $p->where('tab', 'summary'));
    $this->actingAs($m->user)->get("/admin/members/{$m->id}")->assertForbidden();
});

it('records staff notes and pins with an audit trail', function () {
    $m = activeMember();
    $staff = staff('support');

    $this->actingAs($staff)->post("/admin/members/{$m->id}/notes", ['body' => 'Called about a late book; reprint ordered.', 'pinned' => true])->assertRedirect();
    $note = MemberNote::query()->sole();
    expect($note->pinned)->toBeTrue()->and($note->author_id)->toBe($staff->id)
        ->and(DB::table('audit_logs')->where('action', 'member.note_added')->exists())->toBeTrue();

    $this->actingAs($staff)->get("/admin/members/{$m->id}")->assertInertia(fn ($p) => $p->where('member.pinnedNotes.0', 'Called about a late book; reprint ordered.'));

    $this->actingAs($staff)->put("/admin/members/{$m->id}/notes/{$note->id}", ['pinned' => false])->assertRedirect();
    expect($note->fresh()->pinned)->toBeFalse()->and(DB::table('audit_logs')->where('action', 'member.note_unpinned')->exists())->toBeTrue();

    $other = activeMember();
    $this->actingAs($staff)->put("/admin/members/{$other->id}/notes/{$note->id}", ['pinned' => true])->assertNotFound();
    $this->actingAs($staff)->post("/admin/members/{$m->id}/notes", ['body' => 'x'])->assertSessionHasErrors('body');
});

it('shows staff actions on the member in the activity timeline', function () {
    $m = activeMember();
    app(Member360::class)->addNote($m, 'Checked identity on the phone.', false, owner());

    $this->actingAs(owner())->get("/admin/members/{$m->id}?tab=activity")
        ->assertInertia(fn ($p) => $p->where('data.events', fn ($events) => collect($events)->contains(fn ($e) => $e['title'] === 'member · note added')));
});
