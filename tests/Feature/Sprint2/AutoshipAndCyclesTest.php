<?php

use App\Domain\Commerce\Autoship;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Subscription;
use App\Domain\Cycles\CycleEngine;
use App\Domain\Members\Member;
use App\Notifications\PaymentDeclined;
use App\Notifications\RestartReminder;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('renews auto-ship on the first day of the next cycle and keeps the member active', function () {
    $member = activeMember();
    $firstCycle = $member->openCycle();

    $this->travelTo($firstCycle->ends_on->setTime(9, 0));
    $this->artisan('cng:daily')->assertSuccessful();

    $member->refresh();
    $cycle = $member->openCycle();

    expect($member->status)->toBe(Member::STATUS_ACTIVE)
        ->and($cycle->number)->toBe(2)
        ->and($cycle->starts_on->toDateString())->toBe($firstCycle->ends_on->toDateString())
        ->and($cycle->hasBooks())->toBeTrue()
        ->and($member->subscription->next_charge_on->toDateString())->toBe($cycle->ends_on->toDateString())
        ->and(Order::query()->where(['member_id' => $member->id, 'source' => Order::SOURCE_AUTOSHIP, 'status' => Order::STATUS_PAID])->count())->toBe(1);

    // Running the nightly job again the same day changes nothing.
    $this->artisan('cng:daily', ['--force' => true])->assertSuccessful();
    expect(Order::query()->where(['member_id' => $member->id, 'source' => Order::SOURCE_AUTOSHIP])->count())->toBe(1);
});

it('retries a declined renewal twice over five days, then lets the member go dormant', function () {
    $member = activeMember(token: 'fake-vault-decline');
    $renewal = $member->openCycle()->ends_on;

    $this->travelTo($renewal->setTime(9, 0));
    $this->artisan('cng:daily');
    $subscription = $member->subscription()->firstOrFail();
    expect($subscription->status)->toBe(Subscription::PAST_DUE)
        ->and($subscription->next_retry_on->toDateString())->toBe($renewal->addDays(2)->toDateString());
    Notification::assertSentTo($member->user, PaymentDeclined::class);

    $this->travelTo($renewal->addDays(2)->setTime(9, 0));
    $this->artisan('cng:daily');
    expect($subscription->fresh()->next_retry_on->toDateString())->toBe($renewal->addDays(5)->toDateString());

    $this->travelTo($renewal->addDays(5)->setTime(9, 0));
    $this->artisan('cng:daily');
    expect($subscription->fresh()->status)->toBe(Subscription::ACTIVE) // tries again next cycle
        ->and(Order::query()->where(['member_id' => $member->id, 'status' => Order::STATUS_FAILED])->count())->toBe(3)
        ->and(Order::query()->where(['member_id' => $member->id, 'source' => Order::SOURCE_AUTOSHIP, 'status' => Order::STATUS_PAID])->count())->toBe(0);

    // No Books in cycle 2, so the member becomes dormant when it closes.
    $this->travelTo($renewal->addDays(30)->setTime(9, 0));
    $this->artisan('cng:daily');
    $member->refresh();

    expect($member->status)->toBe(Member::STATUS_DORMANT)
        ->and($member->restart_deadline?->toDateString())->toBe($renewal->addDays(30 + 29)->toDateString());
});

it('charges a new card straight away when the last renewal was declined', function () {
    $member = activeMember(token: 'fake-vault-decline');
    $this->travelTo($member->openCycle()->ends_on->setTime(9, 0));
    $this->artisan('cng:daily');

    $this->actingAs($member->user)->post('/books/card', [
        'card' => ['token' => 'fake-ok', 'brand' => 'mastercard', 'last4' => '5454', 'expiry' => '01/32'],
        'ship_to' => shipToUs(),
    ])->assertSessionHasNoErrors();

    expect($member->subscription()->value('status'))->toBe(Subscription::ACTIVE)
        ->and($member->fresh()->openCycle()->hasBooks())->toBeTrue()
        ->and(Order::query()->where(['member_id' => $member->id, 'source' => Order::SOURCE_AUTOSHIP, 'status' => Order::STATUS_PAID])->count())->toBe(1);
});

it('restarts a dormant member who buys within the window, keeping their place; forfeits after the deadline', function () {
    $sponsor = activeMember();
    $member = activeMember($sponsor, autoship: false);
    $other = activeMember($sponsor, autoship: false);
    $end = $member->openCycle()->ends_on;

    // The Books purchase covers cycle 1, so cycle 2 starts active; it ends without one.
    $this->travelTo($end->setTime(9, 0));
    $this->artisan('cng:daily');
    expect($member->fresh()->status)->toBe(Member::STATUS_ACTIVE);

    $this->travelTo($end->addDays(30)->setTime(9, 0));
    $this->artisan('cng:daily');
    expect($member->fresh()->status)->toBe(Member::STATUS_DORMANT);

    // 14 days before the deadline: a reminder.
    $deadline = $member->fresh()->restart_deadline;
    $this->travelTo($deadline->subDays(14)->setTime(9, 0));
    $this->artisan('cng:daily');
    Notification::assertSentTo($member->user, RestartReminder::class, fn (RestartReminder $n) => $n->daysLeft === 14);

    $this->actingAs($member->user)->post('/books/buy', [
        'ship_to' => shipToUs(), 'checkout_key' => (string) Str::uuid(), 'use_saved_card' => true, 'autoship' => false, 'attest_personal_use' => true,
    ])->assertSessionHasNoErrors();

    $member->refresh();
    expect($member->status)->toBe(Member::STATUS_ACTIVE)
        ->and($member->sponsor_id)->toBe($sponsor->id)
        ->and($member->openCycle()->starts_on->toDateString())->toBe($deadline->subDays(14)->toDateString())
        ->and(AuditLog::query()->where(['action' => 'member.restarted', 'target_id' => (string) $member->id])->exists())->toBeTrue();

    // The other dormant member misses the window.
    $this->travelTo($deadline->addDay()->setTime(9, 0));
    $this->artisan('cng:daily');
    $other->refresh();

    expect($other->status)->toBe(Member::STATUS_FORFEITED)
        ->and($other->sponsor_id)->toBe($sponsor->id) // the tree itself never changes
        ->and(AuditLog::query()->where(['action' => 'member.forfeited', 'target_id' => (string) $other->id])->value('meta'))->toMatchArray(['downline_rule' => 'roll_up']);
});

it('lets members skip a month, move the date within the cycle, and cancel with an SMS code', function () {
    $member = activeMember();
    $subscription = $member->subscription;
    $first = $subscription->next_charge_on;

    $this->actingAs($member->user)->post('/books/skip')->assertSessionHasNoErrors();
    expect($subscription->fresh()->next_charge_on->toDateString())->toBe($first->addDays(30)->toDateString());
    $this->post('/books/skip')->assertSessionHasErrors('autoship');

    $window = app(Autoship::class)->dateWindow($subscription->fresh());
    $this->put('/books/date', ['date' => $window['to']->addDay()->toDateString()])->assertSessionHasErrors('date');
    $this->put('/books/date', ['date' => $window['to']->toDateString()])->assertSessionHasNoErrors();

    $this->post('/books/cancel', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/books/cancel', ['code' => smsCodeFor($member->user)])->assertSessionHasNoErrors();
    expect($subscription->fresh()->status)->toBe(Subscription::CANCELLED)
        ->and(app(CycleEngine::class)->isClothingQualified($member->fresh()))->toBeFalse();
});

it('shows the dashboard, Books, Shop and Annual fee screens for an active member', function () {
    $member = activeMember();

    $this->actingAs($member->user);
    $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->component('dashboard')->where('me.status', 'active')->where('me.cycle.day', 1));
    $this->get('/books')->assertOk()->assertInertia(fn ($page) => $page->component('books')->has('orders', 1));
    $this->get('/shop')->assertOk()->assertInertia(fn ($page) => $page->component('shop'));
    $this->get('/annual-fee')->assertOk()->assertInertia(fn ($page) => $page->component('annual-fee'));
});
