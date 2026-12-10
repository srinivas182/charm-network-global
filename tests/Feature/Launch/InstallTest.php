<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;

it('prints a one-time Owner password link on first install, for servers without email yet', function () {
    Notification::fake();
    $this->artisan('cng:install', ['--name' => 'William Isaac Mills', '--email' => 'william@example.com', '--phone' => '+13055550100', '--print-link' => true])
        ->expectsOutputToContain('One-time link to set the Owner password')
        ->expectsOutputToContain('/reset-password/')
        ->assertSuccessful();
    expect(User::query()->where('email', 'william@example.com')->exists())->toBeTrue();

    // Every deploy runs it with --if-missing: nothing happens and no new link is printed.
    $this->artisan('cng:install', ['--if-missing' => true, '--print-link' => true])
        ->expectsOutput('Already installed.')
        ->doesntExpectOutputToContain('One-time link')
        ->assertSuccessful();
    expect(User::query()->where('email', 'william@example.com')->count())->toBe(1);
});
