<?php

beforeEach(fn () => installPlatform());

test('guests are redirected to the login page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

test('members can visit the dashboard', function () {
    $this->actingAs(makeMember()->user)->get('/dashboard')->assertOk();
});
