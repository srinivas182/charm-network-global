<?php

use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('creates signed-in sessions for the k6 load test that open member pages, and never in production', function () {
    activeMember();
    $file = 'storage/framework/testing/load-sessions-test.txt';
    @mkdir(base_path('storage/framework/testing'), 0777, true);

    $this->artisan('cng:load-sessions', ['--count' => 1, '--out' => $file])->assertExitCode(0);
    [$name, $value] = explode('=', trim((string) file_get_contents(base_path($file))), 2);

    $this->withUnencryptedCookies([])->call('GET', '/dashboard', [], [$name => $value])->assertOk();
    @unlink(base_path($file));

    app()->detectEnvironment(fn () => 'production');
    $this->artisan('cng:load-sessions')->assertExitCode(1);
});
