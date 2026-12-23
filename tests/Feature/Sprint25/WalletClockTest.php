<?php

use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('gives the dashboard the wallet and payment clock: withdrawable, hold, next release and next payout (Sprint 25e)', function () {
    [$sponsor] = sponsorLine(2);
    $this->actingAs($sponsor->user);

    $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->component('dashboard')
        ->where('money.availableCents', 0)
        ->where('money.heldCents', 13333)
        ->where('money.nextRelease.cents', 13333)
        ->has('money.nextPayout', fn (Assert $n) => $n->hasAll(['on', 'estimatedCents', 'automatic', 'notes'])));
});
