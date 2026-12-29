<?php

use App\Domain\Commerce\AnnualFees;
use App\Domain\Commerce\FeeSchedule;
use App\Domain\Commerce\OrderItem;
use App\Domain\Members\Member;
use App\Domain\Security\LogSmsVerifier;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 29e · Monthly membership alongside the annual fee (William, 27 Dec 2026). The amount is TO BE CONFIRMED.
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('does not offer monthly membership until CNG sets the amount', function () {
    test()->post('/join', ['name' => 'Ana Buyer', 'email' => 'ana@example.com', 'password' => 'correct horse battery staple 1', 'password_confirmation' => 'correct horse battery staple 1']);
    test()->post('/join/phone/send', ['phone' => '+15550401111']);
    test()->post('/join/phone/verify', ['code' => app(LogSmsVerifier::class)->lastCode('+15550401111')]);
    $this->get('/join/plan')->assertInertia(fn (Assert $p) => $p->where('prices.monthly_cents', null)->etc());
    $this->post('/join/plan', ['annual_plan' => 'monthly', 'distributor_agreement' => true, 'cancellation_right' => true, 'income_disclosure' => true, 'age_18' => true])
        ->assertSessionHasErrors('annual_plan');
});

it('charges the first month at sign-up, then each month from commissions first, and shows it on the fees page', function () {
    setPlanRules(['monthly_fee_cents' => 2999]);
    joinToStepFour('monthly');

    $quote = $this->postJson('/join/books/quote', ['ship_to' => shipToUs()])->json('quote');
    expect(collect($quote['lines'])->pluck('amount_cents', 'kind')->all())->toMatchArray(['monthly_fee' => 2999, 'books' => 19999]);

    $this->post('/join/books/pay', joinPayment())->assertRedirect('/join/done');
    $member = Member::query()->whereHas('user', fn ($q) => $q->where('email', 'ana@example.com'))->sole();
    $fees = FeeSchedule::query()->where('member_id', $member->id)->orderBy('sequence')->get();

    expect($member->annual_plan)->toBe(Member::PLAN_MONTHLY)
        ->and($fees)->toHaveCount(2)
        ->and([$fees[0]->kind, $fees[0]->status, $fees[0]->amount_cents])->toBe([OrderItem::MONTHLY_FEE, FeeSchedule::PAID, 2999])
        ->and([$fees[1]->sequence, $fees[1]->status])->toBe([2, FeeSchedule::DUE])
        ->and($fees[1]->due_on->toDateString())->toBe(now()->addMonthNoOverflow()->toDateString());

    // Month 2 is collected (saved card) and month 3 is scheduled.
    $this->travelTo($fees[1]->due_on->addHours(12));
    expect(app(AnnualFees::class)->collectDue())->toBe(['paid' => 1, 'failed' => 0]);
    $third = FeeSchedule::query()->where(['member_id' => $member->id, 'sequence' => 3])->sole();
    expect($third->status)->toBe(FeeSchedule::DUE)->and($third->amount_cents)->toBe(2999);

    $this->actingAs($member->user)->get('/annual-fee')->assertInertia(fn (Assert $p) => $p
        ->where('plan', 'monthly')
        ->where('nextCharge.amountCents', 2999)
        ->where('paidThisYearCents', 5998)
        ->where('monthlyOffered', 2999)
        ->etc());
});

it('keeps annual members on their plan and shows their next installment', function () {
    joinToStepFour('instalments');
    $this->post('/join/books/pay', joinPayment())->assertRedirect('/join/done');
    $member = Member::query()->whereHas('user', fn ($q) => $q->where('email', 'ana@example.com'))->sole();

    $this->actingAs($member->user)->get('/annual-fee')->assertInertia(fn (Assert $p) => $p
        ->where('plan', 'instalments')->where('nextCharge.dueOn', now()->addMonthNoOverflow()->toDateString())->where('monthlyOffered', null)->etc());
});

it('TO BE CONFIRMED by William: the monthly membership amount, and whether annual members can switch to monthly', function () {})->todo();
