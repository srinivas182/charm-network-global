<?php

use App\Domain\Admin\Capability;
use App\Domain\Admin\StaffRole;
use App\Models\User;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => installPlatform());

it('creates the four default roles from the user-journey document', function () {
    expect(StaffRole::query()->orderBy('id')->pluck('slug')->all())->toBe(['owner', 'support', 'compliance', 'finance'])
        ->and(owner()->hasCapability(Capability::ChangeCompPlan))->toBeTrue();
});

it('checks each admin screen against the role permissions', function () {
    $support = staff('support');
    $finance = staff('finance');
    $compliance = staff('compliance');

    $this->actingAs($support)->get('/admin/members')->assertOk();
    $this->actingAs($support)->get('/admin/comp-plan')->assertForbidden();
    $this->actingAs($support)->get('/admin/staff')->assertForbidden();
    $this->actingAs($finance)->get('/admin/comp-plan')->assertOk();
    $this->actingAs($finance)->get('/admin/payouts')->assertOk();
    $this->actingAs($compliance)->get('/admin/audit-log')->assertOk();
    $this->actingAs($compliance)->get('/admin/ledger')->assertForbidden();
});

it('lets the Owner change a role, but never grant Owner-only powers', function () {
    $support = StaffRole::query()->where('slug', 'support')->firstOrFail();
    $this->actingAs(owner());

    $this->put("/admin/staff/roles/{$support->id}", ['capabilities' => ['dashboard.view', 'members.view', 'kyc.review']])->assertSessionHasNoErrors();
    expect($support->fresh()->capabilities)->toBe(['dashboard.view', 'members.view', 'kyc.review'])
        ->and(AuditLog::query()->where('action', 'staff.role_permissions_changed')->exists())->toBeTrue();

    $this->put("/admin/staff/roles/{$support->id}", ['capabilities' => ['staff.manage']])->assertSessionHasErrors('capabilities');
    $this->put('/admin/staff/roles/'.StaffRole::query()->where('slug', 'owner')->value('id'), ['capabilities' => []])->assertSessionHasErrors('capabilities');
});

it('invites staff, who set a password from the emailed link', function () {
    Notification::fake();
    $this->actingAs(owner());

    $this->post('/admin/staff/invite', [
        'name' => 'Sam Support', 'email' => 'sam@cng.test', 'phone' => '+1 555 040 1234',
        'role_id' => StaffRole::query()->where('slug', 'support')->value('id'),
    ])->assertSessionHasNoErrors();

    $sam = User::query()->where('email', 'sam@cng.test')->firstOrFail();
    expect($sam->staffRole?->slug)->toBe('support')->and($sam->phone_verified_at)->toBeNull();
    Notification::assertSentTo($sam, ResetPassword::class);
});

it('can disable staff (signing them out) but never the last Owner', function () {
    $sam = staff('support');
    $this->actingAs(owner());

    $this->patch("/admin/staff/{$sam->id}", ['disabled' => true, 'reason' => 'Left the company'])->assertSessionHasNoErrors();
    expect($sam->fresh()->isDisabled())->toBeTrue()->and($sam->fresh()->isStaff())->toBeFalse();

    $this->patch('/admin/staff/'.owner()->id, ['role_id' => StaffRole::query()->where('slug', 'support')->value('id'), 'reason' => 'test'])
        ->assertSessionHasErrors('role_id');
    $this->patch('/admin/staff/'.owner()->id, ['disabled' => true, 'reason' => 'test'])->assertSessionHasErrors();
});

it('shows the permission matrix', function () {
    $this->actingAs(owner())->get('/admin/staff')->assertInertia(fn (Assert $page) => $page
        ->component('admin/staff')
        ->has('roles', 4)
        ->has('capabilities', count(Capability::cases())));
});
