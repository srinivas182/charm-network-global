<?php

it('reports healthy services', function () {
    $this->getJson('/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', 'ok')
        ->assertJsonPath('checks.cache', 'ok')
        ->assertJsonPath('checks.queue', 'ok')
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('reports a failing database as degraded with 503', function () {
    config([
        'database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/db.sqlite', 'prefix' => ''],
        'database.default' => 'broken',
    ]);

    $response = $this->getJson('/health');

    config(['database.default' => 'sqlite']); // restore before the test transaction is rolled back

    $response->assertStatus(503)->assertJsonPath('checks.database', 'failing');
});

it('sends security headers on every response', function () {
    $this->get('/')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy');
});
