<?php

use App\Domain\Commerce\AutoshipTerms;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\PurchaseAttestation;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\CompPlan\RetailFocusUpdate;
use App\Domain\Cycles\CycleEngine;
use App\Domain\Settings\CompanyDetails;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('publishes CNG\'s 23 Dec plan as a new version and keeps v30 for earlier commissions (Sprint 25b)', function () {
    $name = RetailFocusUpdate::apply();

    expect($name)->toBe('v30.1')
        ->and(app(CompPlanRepository::class)->current()->rule('clothing_requires_autoship'))->toBeFalse()
        ->and(app(CompPlanRepository::class)->current()->rule('retail_bonus_bps'))->toBe(1000)
        ->and(app(CompPlanRepository::class)->current()->rule('retail_orders_pay_upline'))->toBeFalse()
        ->and(app(CompPlanRepository::class)->at(now()->subDay())->rule('clothing_requires_autoship'))->toBeTrue()
        ->and(RetailFocusUpdate::apply())->toBeNull(); // once only
});

it('opens clothing earnings with a Books purchase in the cycle, without auto-ship, under the new plan', function () {
    RetailFocusUpdate::apply(now()->subMinute()->toImmutable());
    [$top, $noAutoship, $buyer] = sponsorLine(3);
    wearOrder($top, '650.00');
    wearOrder($noAutoship, '650.00');
    $noAutoship->subscription->forceFill(['status' => 'cancelled'])->save();

    expect(app(CycleEngine::class)->isClothingQualified($noAutoship->fresh()))->toBeTrue();

    $order = wearOrder($buyer, '650.00');
    expect(paidBy('shopify_order', $order->id))->toHaveKey($noAutoship->id)
        ->and(CommissionEntry::query()->where(['source_type' => 'shopify_order', 'source_id' => $order->id])->pluck('rule_detail')->implode(' '))->not->toContain('no Books auto-ship');
});

it('asks for the customer verification certification at every Books checkout and records its version', function () {
    $member = activeMember();
    $this->actingAs($member->user);
    $key = (string) Str::uuid();

    $this->post('/books/buy', ['ship_to' => shipToUs(), 'checkout_key' => $key, 'use_saved_card' => true])
        ->assertSessionHasErrors(PurchaseAttestation::FIELD);
    $this->post('/books/buy', ['ship_to' => shipToUs(), 'checkout_key' => $key, 'use_saved_card' => true, 'autoship' => false, PurchaseAttestation::FIELD => true])
        ->assertSessionHasNoErrors();

    expect(Order::query()->where('idempotency_key', $key)->value('attestation_version'))->toBe(PurchaseAttestation::VERSION);
});

it('shows box 2 with the support contact, statement name, notice period and cancel link', function () {
    app(CompanyDetails::class)->save(['returns_address' => CompanyDetails::DEFAULTS['returns_address'], 'support_email' => 'support@cng.test',
        'support_phone' => '+1 770 555 0100', 'billing_descriptor' => 'CHARM NETWORK'], 'Support details', owner());

    $terms = app(AutoshipTerms::class)->toArray();
    expect($terms)->toMatchArray(['version' => AutoshipTerms::VERSION, 'support' => 'support@cng.test / +1 770 555 0100', 'descriptor' => 'CHARM NETWORK', 'noticeBusinessDays' => 2])
        ->and($terms['cancelUrl'])->toEndWith('/books#autoship');

    $this->actingAs(activeMember(autoship: false)->user)->get('/books')
        ->assertInertia(fn (Assert $p) => $p->where('autoshipTerms.support', 'support@cng.test / +1 770 555 0100'));
});

it('cancels auto-ship with one click and no code', function () {
    $member = activeMember();
    $this->actingAs($member->user)->post('/books/cancel', ['reason' => 'Ordering by hand'])->assertSessionHasNoErrors();

    expect($member->subscription->fresh()->status)->toBe('cancelled');
});
