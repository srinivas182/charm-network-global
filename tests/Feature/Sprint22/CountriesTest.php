<?php

use App\Domain\Commerce\Order;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Markets\ExchangeRates;
use App\Domain\Markets\FxClient;
use App\Domain\Markets\Market;
use App\Domain\Markets\Markets;
use App\Domain\Members\Member;
use App\Domain\Payouts\PayoutService;
use App\Domain\Security\LogSmsVerifier;
use App\Domain\Tax\TaxService;
use App\Jobs\CommitOrderTax;
use App\Notifications\MarketOpened;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

const ALL_CHECKS = ['legal_review' => true, 'documents' => true, 'shipping' => true, 'tax' => true, 'payouts' => true];

function mexicoAddress(array $o = []): array
{
    return array_replace(['name' => 'Ana López', 'line1' => 'Av. Reforma 222', 'line2' => '', 'city' => 'Ciudad de México', 'region' => 'CDMX', 'postal_code' => '06600', 'country' => 'MX', 'phone' => ''], $o);
}

function openMexico(array $settings = []): void
{
    app(Markets::class)->save('MX', array_replace(['shipping_cents' => '3200', 'tax_mode' => 'duties_notice', 'payout_providers' => ['payquicker', 'paymenture'], 'checklist' => ALL_CHECKS], $settings), owner());
    app(Markets::class)->open('MX', 'Counsel approved, Lulu ships to MX', owner());
}

function joinFrom(string $country): TestResponse
{
    return test()->post('/join', ['name' => 'Ana López', 'email' => 'ana@example.mx', 'password' => 'correct horse battery staple 1', 'password_confirmation' => 'correct horse battery staple 1', 'country' => $country]);
}

it('starts with only the United States open', function () {
    expect(app(Markets::class)->openCodes())->toBe(['US']);
    $this->get('/join')->assertInertia(fn ($p) => $p->component('join/account')->where('markets.0.code', 'US')->has('markets', 1)
        ->where('closedCountries', fn ($list) => collect($list)->pluck('code')->contains('MX') && ! collect($list)->pluck('code')->contains('CU')));
});

it('keeps people in closed countries on a waiting list, and emails them once when the country opens', function () {
    joinFrom('MX')->assertSessionHasErrors('country');
    $this->post('/join/waitlist', ['name' => 'Ana López', 'email' => 'ANA@example.mx', 'country' => 'MX'])->assertSessionHas('status');
    $this->post('/join/waitlist', ['name' => 'Ana', 'email' => 'ana@example.mx', 'country' => 'MX']); // same person, no duplicate
    $this->post('/join/waitlist', ['name' => 'Xavier', 'email' => 'x@example.com', 'country' => 'IR'])->assertSessionHasErrors('country');
    expect(DB::table('market_waitlist')->count())->toBe(1);

    openMexico();
    Notification::assertSentOnDemand(MarketOpened::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'ana@example.mx' && $n->country === 'Mexico');
    expect(DB::table('market_waitlist')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'markets.opened')->exists())->toBeTrue();
});

it('lets people in an open country join, with that country\'s extra terms recorded', function () {
    openMexico(['terms' => ['en' => 'You may cancel within 10 business days for a full refund.', 'es' => 'Puedes cancelar en 10 días hábiles con reembolso total.']]);
    joinFrom('MX')->assertRedirect('/join/phone');
    $this->post('/join/phone/send', ['phone' => '+525512345678']);
    $this->post('/join/phone/verify', ['code' => app(LogSmsVerifier::class)->lastCode('+525512345678')]);
    $this->get('/join/plan')->assertInertia(fn ($p) => $p->where('country.code', 'MX')->where('country.terms', 'You may cancel within 10 business days for a full refund.'));
    $agree = ['annual_plan' => 'lump_sum', 'distributor_agreement' => true, 'cancellation_right' => true, 'income_disclosure' => true, 'age_18' => true];
    $this->post('/join/plan', $agree)->assertSessionHasErrors('country_terms');
    $this->post('/join/plan', $agree + ['country_terms' => true])->assertRedirect('/join/books');

    $quote = $this->postJson('/join/books/quote', ['ship_to' => mexicoAddress()])->assertOk()->json('quote');
    expect(collect($quote['lines'])->firstWhere('kind', 'shipping')['amount_cents'])->toBe(3200)
        ->and($quote['tax_cents'])->toBe(0)->and($quote['duties_notice'])->toBeTrue();

    $this->post('/join/books/pay', ['ship_to' => mexicoAddress(), 'card' => ['token' => 'fake-ok', 'brand' => 'visa', 'last4' => '4242', 'expiry' => '09/31'], 'autoship' => true, 'autoship_terms' => true, 'certify_retail_customer' => true, 'checkout_key' => (string) Str::uuid()])->assertRedirect('/join/done');
    $member = Member::query()->latest('id')->firstOrFail();
    expect($member->country)->toBe('MX')->and(DB::table('agreement_acceptances')->where('user_id', $member->user_id)->where('document', 'country_terms_MX')->value('version'))->not->toBeNull();

    $order = Order::query()->where('member_id', $member->id)->firstOrFail();
    (new CommitOrderTax($order->id))->handle(app(TaxService::class), app(Markets::class));
    expect($order->fresh()->tax_status)->toBe('not_applicable');
});

it('only accepts open countries for new addresses, but never cuts off members already there', function () {
    $m = activeMember();
    $this->actingAs($m->user)->postJson('/books/quote', ['ship_to' => mexicoAddress()])->assertJsonValidationErrors('ship_to.country');
    $this->actingAs($m->user)->postJson('/books/quote', ['ship_to' => mexicoAddress(['country' => 'CU'])])->assertJsonValidationErrors('ship_to.country');

    openMexico();
    $this->actingAs($m->user)->postJson('/books/quote', ['ship_to' => mexicoAddress()])->assertOk();

    // Mexico closes again: a member who lives there keeps ordering; others cannot add it.
    $m->forceFill(['country' => 'MX'])->save();
    app(Markets::class)->close('MX', 'Paused while counsel reviews', owner());
    $this->actingAs($m->user->fresh())->postJson('/books/quote', ['ship_to' => mexicoAddress()])->assertOk();
    $other = activeMember();
    $this->actingAs($other->user)->postJson('/books/quote', ['ship_to' => mexicoAddress()])->assertJsonValidationErrors('ship_to.country');
    expect(fn () => app(Markets::class)->close('US', 'test', owner()))->toThrow(InvalidArgumentException::class);
});

it('uses each country\'s postal and state rules', function () {
    app(Markets::class)->save('JM', ['payout_providers' => ['payquicker'], 'checklist' => ALL_CHECKS], owner());
    app(Markets::class)->open('JM', 'Counsel approved', owner());
    $m = activeMember();
    $this->actingAs($m->user)->postJson('/books/quote', ['ship_to' => mexicoAddress(['country' => 'JM', 'region' => '', 'postal_code' => '', 'city' => 'Kingston'])])->assertOk();
    $this->actingAs($m->user)->postJson('/books/quote', ['ship_to' => mexicoAddress(['country' => 'US', 'region' => '', 'postal_code' => ''])])->assertJsonValidationErrors(['ship_to.region', 'ship_to.postal_code']);
});

it('opens a country only when the checklist is done, never a sanctioned one, and only for permitted staff', function () {
    app(Markets::class)->save('MX', ['payout_providers' => ['payquicker'], 'checklist' => ['legal_review' => true]], owner());
    expect(fn () => app(Markets::class)->open('MX', 'Too early', owner()))->toThrow(InvalidArgumentException::class, 'Complete every checklist item');
    app(Markets::class)->save('MX', ['payout_providers' => [], 'checklist' => ALL_CHECKS], owner());
    expect(fn () => app(Markets::class)->open('MX', 'No payouts', owner()))->toThrow(InvalidArgumentException::class, 'payout provider');
    expect(fn () => app(Markets::class)->open('CU', 'Never', owner()))->toThrow(InvalidArgumentException::class);

    $this->actingAs(staff('support'))->get('/admin/countries')->assertForbidden();
    $this->actingAs(owner())->get('/admin/countries')->assertOk()->assertInertia(fn ($p) => $p->component('admin/markets')
        ->where('countries', fn ($c) => collect($c)->firstWhere('code', 'CU')['sanctioned'] === true && collect($c)->firstWhere('code', 'US')['status'] === 'open'));
    $this->actingAs(owner())->put('/admin/countries/MX', ['shipping_cents' => 2900, 'tax_mode' => 'sales_tax', 'payout_providers' => ['payquicker'], 'checklist' => ALL_CHECKS])->assertRedirect();
    $this->actingAs(owner())->post('/admin/countries/MX/open', ['reason' => 'Counsel approved'])->assertSessionHasNoErrors();
    expect(Market::query()->find('MX')->isOpen())->toBeTrue()->and(Market::query()->find('MX')->tax_mode)->toBe('sales_tax');
});

it('blocks payouts where CNG\'s payout provider does not work', function () {
    $m = activeMember();
    $payouts = app(PayoutService::class);
    expect($payouts->blockers($m))->not->toContain('Payouts are not available in your country yet');
    openMexico(['payout_providers' => ['payquicker']]); // CNG pays through Paymenture by default
    $m->forceFill(['country' => 'MX'])->save();
    expect($payouts->blockers($m))->toContain('Payouts are not available in your country yet');
});

it('shows approximate local amounts from daily rates without floating point, and hides stale rates', function () {
    expect(FxClient::parse('{"base":"USD","rates":{"MXN":17.234567891,"CAD":1.35,"JPY":151}}', ['MXN', 'CAD', 'JPY']))->toBe(['MXN' => 17_234_567, 'CAD' => 1_350_000, 'JPY' => 151_000_000])
        ->and(ExchangeRates::localMinor(25332, 17_234_567, 2))->toBe(436_586)   // $253.32 ≈ MX$4,365.86 (rounded down)
        ->and(ExchangeRates::localMinor(10000, 151_000_000, 0))->toBe(15_100); // $100 ≈ ¥15,100

    openMexico();
    app(IntegrationVault::class)->save(Provider::Fx, Mode::Sandbox, ['app_id' => 'test-app-id'], owner());
    Http::fake(['openexchangerates.org/*' => Http::response('{"rates":{"MXN":17.5}}')]);
    $this->artisan('cng:fx-refresh')->assertSuccessful();
    expect(DB::table('exchange_rates')->where('currency', 'MXN')->value('micro_per_usd'))->toBe(17_500_000);

    $m = activeMember();
    $m->forceFill(['country' => 'MX'])->save();
    $this->actingAs($m->user)->get('/wallet')->assertInertia(fn ($p) => $p->where('auth.member.fx.currency', 'MXN'));
    $quote = $this->actingAs($m->user)->postJson('/books/quote', ['ship_to' => mexicoAddress()])->json('quote');
    expect($quote['local'])->toBe(['currency' => 'MXN', 'decimals' => 2, 'minor' => intdiv($quote['total_cents'] * 17_500_000, 1_000_000)]);

    $this->travel(4)->days();
    expect(app(ExchangeRates::class)->forCountry('MX'))->toBeNull();
});

it('keeps US sales tax and tax reporting unchanged', function () {
    $m = activeMember();
    $quote = $this->actingAs($m->user)->postJson('/books/quote', ['ship_to' => shipToUs()])->json('quote');
    expect($quote['duties_notice'])->toBeFalse()->and($quote['local'])->toBeNull();
});

it('uses the countries and order of opening confirmed by CNG')->todo();
