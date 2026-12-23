<?php

use App\Domain\Compliance\Compliance;
use App\Domain\Compliance\HonestyReceipts;
use App\Domain\Compliance\RetailSale;
use App\Domain\Risk\RiskCase;
use App\Domain\Risk\RiskScanner;
use App\Notifications\RetailReceipt;
use App\Notifications\RetailReceiptReminder;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function honestyReceipt(array $overrides = []): array
{
    return array_replace([
        'sold_on' => now()->toDateString(), 'customer_name' => 'Maria Lopez', 'customer_email' => 'Maria.Lopez@example.com',
        'product' => 'book', 'quantity' => 1, 'amount' => '199.99', 'payment_method' => 'money_order', 'certify' => true,
    ], $overrides);
}

/** Records a receipt and returns the token emailed to the customer. */
function recordReceipt(object $test, array $overrides = []): string
{
    $test->post('/retail-log', honestyReceipt($overrides))->assertSessionHasNoErrors();
    $token = null;
    Notification::assertSentTo(new AnonymousNotifiable, RetailReceipt::class, function (RetailReceipt $n) use (&$token): bool {
        $token = $n->token;

        return true;
    });

    return (string) $token;
}

it('records an Honesty Receipt with the client\'s fields and certification, and emails the customer a receipt (Sprint 25c)', function () {
    $member = activeMember();
    $this->actingAs($member->user);

    recordReceipt($this);

    $sale = RetailSale::query()->firstOrFail();
    expect($sale)->customer_email->toBe('maria.lopez@example.com')->product->toBe('book')->quantity->toBe(1)->items->toBe('1 × Book')
        ->amount_cents->toBe(19999)->payment_method->toBe('money_order')->receipt_status->toBe('awaiting')
        ->certification_version->toBe(HonestyReceipts::VERSION)->certified_at->not->toBeNull()
        ->and($sale->receipt_token_hash)->toHaveLength(64);

    Notification::assertSentTo(new AnonymousNotifiable, RetailReceipt::class, function (RetailReceipt $n, array $channels, AnonymousNotifiable $to): bool {
        $mail = $n->toMail($to);

        return array_key_first($to->routes['mail']) === 'maria.lopez@example.com'
            && str_contains($mail->actionUrl, '/receipt/'.$n->token)
            && str_contains(implode(' ', $mail->introLines), 'Money order');
    });

    $this->get('/retail-log')->assertInertia(fn (Assert $p) => $p->where('sales.0.receipt', 'awaiting')->where('receipts.awaiting', 1)
        ->where('certification', HonestyReceipts::CERTIFICATION));
});

it('requires every field of the form and the certification tick', function () {
    $this->actingAs(activeMember()->user);

    $this->post('/retail-log', honestyReceipt(['customer_name' => 'Maria', 'customer_email' => '', 'product' => 'shoes', 'quantity' => 0, 'payment_method' => 'paypal', 'certify' => false]))
        ->assertSessionHasErrors(['customer_name', 'customer_email', 'product', 'quantity', 'payment_method', 'certify']);
    expect(RetailSale::query()->count())->toBe(0);
});

it('refuses a "customer" who has a Charm Network Global account (outside the network only)', function () {
    $member = activeMember();
    $other = activeMember();
    $this->actingAs($member->user);

    $this->post('/retail-log', honestyReceipt(['customer_email' => strtoupper($other->user->email)]))->assertSessionHasErrors('customer_email');
    $this->post('/retail-log', honestyReceipt(['customer_email' => $member->user->email]))->assertSessionHasErrors('customer_email');
    Notification::assertNotSentTo(new AnonymousNotifiable, RetailReceipt::class);
});

it('lets the customer confirm the sale with one click: opening the link changes nothing', function () {
    $this->actingAs(activeMember()->user);
    $token = recordReceipt($this);
    auth()->logout();

    $this->get("/receipt/{$token}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('receipt-confirm')->where('state', 'open')->where('sale.amount', '$199.99'));
    expect(RetailSale::query()->value('receipt_status'))->toBe('awaiting');

    $this->post("/receipt/{$token}", ['answer' => 'yes'])->assertInertia(fn (Assert $p) => $p->where('state', 'thanks_yes'));
    expect(RetailSale::query()->value('receipt_status'))->toBe('verified');

    // Answered once only.
    $this->post("/receipt/{$token}", ['answer' => 'no'])->assertInertia(fn (Assert $p) => $p->where('state', 'invalid'));
    $this->get("/receipt/{$token}")->assertInertia(fn (Assert $p) => $p->where('state', 'verified'));
    expect(RetailSale::query()->value('receipt_status'))->toBe('verified');
});

it('opens a compliance case when the customer says they did not buy, and drops the sale from the retail share', function () {
    $member = activeMember();
    $this->actingAs($member->user);
    $token = recordReceipt($this);

    $this->post("/receipt/{$token}", ['answer' => 'no'])->assertInertia(fn (Assert $p) => $p->where('state', 'thanks_no'));

    $case = RiskCase::query()->where('rule', 'retail_disputed')->firstOrFail();
    expect($case->members->pluck('id')->all())->toBe([$member->id])
        ->and($case->evidence['customer_email'])->toBe('m•••@example.com')
        ->and(app(Compliance::class)->retailMeter($member)['retailCents'])->toBe(0);

    // The member cannot delete a receipt the customer has answered.
    $this->delete('/retail-log/'.RetailSale::query()->value('id'));
    expect(RetailSale::query()->count())->toBe(1);
});

it('marks receipts nobody answered within 30 days as unconfirmed, and rejects bad links', function () {
    $this->actingAs(activeMember()->user);
    $token = recordReceipt($this);

    $this->travel(31)->days();
    expect(app(HonestyReceipts::class)->expireUnanswered())->toBe(1);
    $this->post("/receipt/{$token}", ['answer' => 'yes'])->assertInertia(fn (Assert $p) => $p->where('state', 'invalid'));
    $this->get('/receipt/'.str_repeat('a', 48))->assertInertia(fn (Assert $p) => $p->where('state', 'invalid'));
    $this->get('/receipt/short')->assertNotFound();
});

it('flags the same customer email on several members\' receipts', function () {
    foreach ([activeMember(), activeMember()] as $m) {
        $this->actingAs($m->user)->post('/retail-log', honestyReceipt())->assertSessionHasNoErrors();
    }

    app(RiskScanner::class)->scanAll();
    expect(RiskCase::query()->where('rule', 'shared_retail_customer')->count())->toBe(1);
});

it('reminds members without a receipt on the 1st and urgently 7, 3 and 1 days before month end, once each', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-20 12:00', 'America/New_York'));
    $without = activeMember();
    $with = activeMember();
    $this->actingAs($with->user)->post('/retail-log', honestyReceipt(['sold_on' => '2027-01-05']))->assertSessionHasNoErrors();
    $receipts = app(HonestyReceipts::class);
    expect($receipts->remind(CarbonImmutable::parse('2027-01-20')))->toBe(0);

    expect($receipts->remind(CarbonImmutable::parse('2027-01-25')))->toBe(1) // 7 days left
        ->and($receipts->remind(CarbonImmutable::parse('2027-01-25')))->toBe(0) // once only
        ->and($receipts->remind(CarbonImmutable::parse('2027-01-29')))->toBe(1) // 3 days left
        ->and($receipts->remind(CarbonImmutable::parse('2027-01-31')))->toBe(1); // last day

    Notification::assertSentTo($without->user, RetailReceiptReminder::class, fn (RetailReceiptReminder $n): bool => $n->daysLeft === 1 && str_contains($n->title(), 'last day'));
    Notification::assertNotSentTo($with->user, RetailReceiptReminder::class);

    // On 1 February: last month had no receipt.
    expect($receipts->remind(CarbonImmutable::parse('2027-02-01')))->toBe(1);
    Notification::assertSentTo($without->user, RetailReceiptReminder::class, fn (RetailReceiptReminder $n): bool => $n->daysLeft === null && $n->month === '2027-01');
    expect(DB::table('retail_receipt_reminders')->where('member_id', $without->id)->count())->toBe(4);
});

it('shows staff each member\'s receipts on A11', function () {
    $member = activeMember();
    $this->actingAs($member->user);
    recordReceipt($this);

    $this->actingAs(owner())->get('/admin/kyc')->assertInertia(fn (Assert $p) => $p->component('admin/kyc')
        ->where('retail.0.receipts', ['verified' => 0, 'awaiting' => 1, 'disputed' => 0, 'unconfirmed' => 0])
        ->has('withoutReceipt'));
});
