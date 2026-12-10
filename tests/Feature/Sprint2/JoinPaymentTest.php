<?php

use App\Domain\Commerce\FeeSchedule;
use App\Domain\Commerce\Fulfilment;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\PaymentMethod;
use App\Domain\Commerce\Subscription;
use App\Domain\Cycles\MemberCycle;
use App\Domain\Markets\Market;
use App\Domain\Members\Member;
use App\Domain\Security\LogSmsVerifier;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function joinToStepFour(string $plan = 'instalments', string $phone = '+15550401111'): void
{
    test()->post('/join', ['name' => 'Ana Buyer', 'email' => 'ana@example.com', 'password' => 'correct horse battery staple 1', 'password_confirmation' => 'correct horse battery staple 1']);
    test()->post('/join/phone/send', ['phone' => $phone]);
    test()->post('/join/phone/verify', ['code' => app(LogSmsVerifier::class)->lastCode($phone)]);
    test()->post('/join/plan', ['annual_plan' => $plan, 'distributor_agreement' => true, 'cancellation_right' => true, 'income_disclosure' => true, 'age_18' => true])->assertRedirect('/join/books');
}

function joinPayment(array $overrides = []): array
{
    return array_replace_recursive([
        'ship_to' => shipToUs(['name' => 'Ana Buyer']),
        'card' => ['token' => 'fake-ok', 'brand' => 'visa', 'last4' => '4242', 'expiry' => '09/31'],
        'autoship' => true,
        'checkout_key' => (string) Str::uuid(),
    ], $overrides);
}

it('quotes the join order: join fee, Books, flat US shipping and tax', function () {
    joinToStepFour();

    $quote = $this->postJson('/join/books/quote', ['ship_to' => shipToUs()])->assertOk()->json('quote');

    expect(collect($quote['lines'])->pluck('amount_cents', 'kind')->all())->toBe(['join_fee' => 3333, 'books' => 19999, 'shipping' => 2000])
        ->and($quote['total_cents'])->toBe(25332);

    // Since Sprint 22 a country must be open before it can be an address.
    $this->postJson('/join/books/quote', ['ship_to' => shipToUs(['country' => 'GB', 'region' => 'LND'])])->assertJsonValidationErrors('ship_to.country');
    Market::query()->create(['country' => 'GB', 'status' => 'open', 'tax_mode' => 'duties_notice', 'payout_providers' => ['payquicker'], 'checklist' => []]);
    $intl = $this->postJson('/join/books/quote', ['ship_to' => shipToUs(['country' => 'GB', 'region' => 'LND'])])->json('quote');
    expect(collect($intl['lines'])->firstWhere('kind', 'shipping')['amount_cents'])->toBe(2500);
});

it('activates the member only after the card is approved, with cycle, fees, auto-ship and print job', function () {
    joinToStepFour('instalments');

    $this->post('/join/books/pay', joinPayment(['card' => ['token' => 'fake-decline']]))->assertSessionHasErrors('card');
    expect(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse()
        ->and(Order::query()->where('status', Order::STATUS_FAILED)->count())->toBe(1);

    $this->post('/join/books/pay', joinPayment())->assertRedirect('/join/done');

    $member = Member::query()->whereHas('user', fn ($q) => $q->where('email', 'ana@example.com'))->firstOrFail();
    $order = Order::query()->where('member_id', $member->id)->firstOrFail();
    $cycle = MemberCycle::query()->where('member_id', $member->id)->firstOrFail();

    expect($member->status)->toBe(Member::STATUS_ACTIVE)
        ->and($member->sponsor_id)->toBe(3333)
        ->and($order->status)->toBe(Order::STATUS_PAID)
        ->and($order->total_cents)->toBe(25332)
        ->and($order->reference)->toStartWith('CNG-')
        ->and($cycle->number)->toBe(1)
        ->and($cycle->books_order_id)->toBe($order->id)
        ->and($cycle->ends_on->diffInDays($cycle->starts_on, true))->toEqual(30)
        ->and(PaymentMethod::query()->where('member_id', $member->id)->value('last4'))->toBe('4242')
        ->and(Subscription::query()->where('member_id', $member->id)->value('next_charge_on')->toDateString())->toBe($cycle->ends_on->toDateString())
        ->and(Fulfilment::query()->where('order_id', $order->id)->value('lulu_job_id'))->toBe('fake-'.$order->reference)
        ->and($order->fresh()?->tax_status)->toBe('committed');

    $fees = FeeSchedule::query()->where('member_id', $member->id)->orderBy('sequence')->get();
    expect($fees->pluck('status', 'kind')->all())->toBe(['join_fee' => 'paid', 'instalment' => 'due'])
        ->and($fees->where('kind', 'instalment')->count())->toBe(3)
        ->and($fees->where('kind', 'instalment')->sum('amount_cents'))->toBe(16665);

    $this->get('/join/done')->assertOk();
});

it('never charges twice for a double-clicked Pay button', function () {
    joinToStepFour('lump_sum');
    $payment = joinPayment();

    $this->post('/join/books/pay', $payment)->assertRedirect('/join/done');
    $this->post('/join/books/pay', $payment);

    expect(Order::query()->count())->toBe(1)
        ->and(Order::query()->value('total_cents'))->toBe(17998 + 19999 + 2000)
        ->and(Member::query()->count())->toBe(2);
});

it('cancels the charge if the email was taken by someone else before payment completed', function () {
    joinToStepFour();
    User::factory()->create(['email' => 'ana@example.com']);

    $this->post('/join/books/pay', joinPayment())->assertSessionHasErrors('email');

    expect(Order::query()->count())->toBe(0); // checked before charging, so nothing was charged
});
