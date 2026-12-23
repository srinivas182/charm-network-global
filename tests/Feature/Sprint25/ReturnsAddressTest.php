<?php

use App\Domain\Settings\CompanyDetails;
use App\Notifications\BookShipped;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('shows the returns address CNG gave to members on every page (Sprint 25i)', function () {
    [$member] = sponsorLine(1);
    $this->actingAs($member->user);

    $this->get('/books')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('company.returnsAddress', ['Charm Network Global / Billy Isaac', '305 Trilith Pkwy Ste 300 #1888', 'Fayetteville, GA 30214', 'United States'])
        ->where('company.supportEmail', null));
});

it('puts the returns address in Books emails', function () {
    $mail = (new BookShipped('CNG-1001', null))->toMail(owner());

    expect(implode(' ', $mail->introLines))->toContain('305 Trilith Pkwy Ste 300 #1888, Fayetteville, GA 30214');
});

it('lets help-center staff change the returns address and support contact, with an audited reason', function () {
    $this->actingAs(owner());

    $this->put('/admin/help/company', [
        'returns_address' => "CNG Returns\n1 Peachtree St\nAtlanta, GA 30303",
        'support_email' => 'support@charmnetworkglobal.com',
        'support_phone' => '+1 (770) 555-0100',
        'billing_descriptor' => 'CHARM NETWORK GLOBAL',
        'reason' => 'New warehouse address',
    ])->assertRedirect();

    expect(app(CompanyDetails::class)->get())->toMatchArray(['support_email' => 'support@charmnetworkglobal.com', 'billing_descriptor' => 'CHARM NETWORK GLOBAL'])
        ->and(app(CompanyDetails::class)->returnsLines())->toBe(['CNG Returns', '1 Peachtree St', 'Atlanta, GA 30303'])
        ->and(AuditLog::query()->where('action', 'company.details_changed')->value('reason'))->toBe('New warehouse address');

    $this->put('/admin/help/company', ['returns_address' => 'x', 'support_email' => 'not-an-email', 'reason' => ''])
        ->assertSessionHasErrors(['returns_address', 'support_email', 'reason']);
});

it('keeps the company details away from members', function () {
    [$member] = sponsorLine(1);
    $this->actingAs($member->user)->put('/admin/help/company', ['returns_address' => 'Somewhere else 12345', 'reason' => 'trying'])->assertForbidden();
});
