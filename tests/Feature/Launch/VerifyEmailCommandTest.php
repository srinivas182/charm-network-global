<?php

use App\Models\User;
use App\Support\Audit\AuditLog;

it('confirms a staff email from the server and audits it, but never a member-only account', function () {
    installPlatform();
    $owner = User::query()->whereHas('staffRole')->firstOrFail();
    $owner->forceFill(['email' => 'admin@charmnetworkglobal.com', 'email_verified_at' => null])->save();

    $this->artisan('cng:verify-email', ['email' => 'admin@charmnetworkglobal.com'])->expectsOutputToContain('Email confirmed')->assertSuccessful();
    expect($owner->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'user.email_verified_on_server')->exists())->toBeTrue();

    $member = makeMember(user: ['email_verified_at' => null])->user;
    $this->artisan('cng:verify-email', ['email' => $member->email])->assertFailed();
    expect($member->fresh()->hasVerifiedEmail())->toBeFalse();
});
