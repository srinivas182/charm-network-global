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

    // Safe to run again (the deploy script runs it whenever the root member is missing).
    $this->artisan('cng:install', ['--email' => 'william@example.com'])->assertSuccessful();
    expect(User::query()->where('email', 'william@example.com')->count())->toBe(1);
});
