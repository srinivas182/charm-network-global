<?php

use App\Models\User;
use App\Support\Audit\AuditLogger;

it('records who did what, to what, and why', function () {
    $admin = User::factory()->create();
    $member = User::factory()->create();

    $log = app(AuditLogger::class)->record('override.restart_window.extended', $member, reason: 'Family emergency', meta: ['until' => '2027-01-11'], actor: $admin);

    expect($log->fresh())
        ->actor_type->toBe('user')
        ->actor_id->toBe($admin->id)
        ->action->toBe('override.restart_window.extended')
        ->target_id->toBe((string) $member->id)
        ->reason->toBe('Family emergency')
        ->meta->toBe(['until' => '2027-01-11']);
});

it('records system actions without an actor', function () {
    expect(app(AuditLogger::class)->record('position.forfeited', 'member:3790')->actor_type)->toBe('system');
});

it('cannot be changed or deleted', function (string $operation) {
    $log = app(AuditLogger::class)->record('test.event');

    $operation === 'update' ? $log->update(['action' => 'tampered']) : $log->delete();
})->with(['update', 'delete'])->throws(LogicException::class);
