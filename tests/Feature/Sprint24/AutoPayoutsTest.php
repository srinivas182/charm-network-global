<?php

use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\Members\Member;
use App\Domain\Payouts\AutoPayoutSettings;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutBatch;
use App\Domain\Payouts\PayoutService;
use App\Notifications\PayoutUpdate;
use App\Support\Audit\AuditLog;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function readyToBePaid(Member $member, string $account): void
{
    $member->loadMissing('user');
    app(PayoutService::class)->linkAccount($member, $account, $member->user);
    TaxForm::create(['member_id' => $member->id, 'form' => 'w9', 'status' => TaxForm::APPROVED, 'legal_name' => 'X', 'tin_type' => 'ssn', 'tin' => str_pad((string) (100000000 + $member->id), 9, '0'), 'tin_last4' => substr((string) (100000000 + $member->id), -4), 'country' => 'US', 'address' => [], 'signed_name' => 'X', 'signed_at' => now()]);
    KycCheck::create(['member_id' => $member->id, 'document_type' => 'passport', 'front_path' => 'kyc/x.bin', 'status' => 'approved']);
}

/** Moves the clock to the next automatic payout day, at 10am platform time. */
function travelToPayoutDay(): CarbonImmutable
{
    $day = app(AutoPayoutSettings::class)->nextRunOn(app(PlatformClock::class)->today());
    test()->travelTo($day->setTime(10, 0));

    return $day;
}

function fundAutoPayouts(int $cents): void
{
    $owner = owner();
    test()->actingAs($owner)->post('/admin/payouts/fund', ['amount_cents' => $cents, 'reference' => 'WIRE-24', 'code' => smsCodeFor($owner)])->assertSessionHasNoErrors();
}

it('schedules monthly on the 1st by default, or weekly, in the platform time zone', function () {
    $settings = app(AutoPayoutSettings::class);
    $tz = app(PlatformClock::class)->timezone();

    expect($settings->get()['frequency'])->toBe('monthly')
        ->and($settings->get()['auto_limit_cents'])->toBe(250000)
        ->and($settings->nextRunOn(CarbonImmutable::parse('2026-12-21', $tz))->toDateString())->toBe('2027-01-01')
        ->and($settings->nextRunOn(CarbonImmutable::parse('2027-01-01', $tz))->toDateString())->toBe('2027-01-01');

    $owner = owner();
    $form = ['enabled' => true, 'paused' => false, 'frequency' => 'weekly', 'day_of_month' => 1, 'weekday' => 5, 'auto_limit_cents' => 100000, 'reason' => 'Weekly payouts agreed'];
    $this->actingAs($owner)->post('/admin/payouts/auto', $form + ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/admin/payouts/auto', $form + ['code' => smsCodeFor($owner)])->assertSessionHasNoErrors();

    expect($settings->nextRunOn(CarbonImmutable::parse('2026-12-21', $tz))->toDateString())->toBe('2026-12-25') // the next Friday
        ->and(AuditLog::query()->where('action', 'payouts.auto_settings_changed')->value('reason'))->toBe('Weekly payouts agreed');
});

it('pays automatically on the payout day, within the limit and the funding, and tells the member', function () {
    [$upline, $member] = sponsorLine(2);
    readyToBePaid($upline, 'upline@example.com');
    readyToBePaid($member, 'member@example.com');
    $this->travel(14)->days();
    fundAutoPayouts(20000); // enough for the upline's $133.33, not for both

    travelToPayoutDay();
    $this->artisan('cng:daily')->assertSuccessful();

    $auto = PayoutBatch::query()->where('automatic', true)->sole();
    expect($auto->status)->not->toBe(PayoutBatch::DRAFT)
        ->and($auto->payouts()->pluck('member_id')->all())->toBe([$upline->id])
        ->and($auto->approved_by)->toBeNull()
        ->and(app(AutoPayoutSettings::class)->get()['funded_cents'])->toBe(20000 - 13333);

    Notification::assertSentTo($upline->user, PayoutUpdate::class, fn (PayoutUpdate $n) => $n->status === 'sent' && $n->cents === 13333);
    expect(AuditLog::query()->where('action', 'payouts.auto_run')->latest('id')->value('meta'))->toMatchArray(['paid' => 1, 'total' => '$133.33']);

    // Running the day again changes nothing.
    $this->artisan('cng:daily', ['--force' => true])->assertSuccessful();
    expect(PayoutBatch::query()->where('automatic', true)->count())->toBe(1)
        ->and(Payout::query()->where('member_id', $upline->id)->count())->toBe(1);
});

it('leaves payouts over the automatic limit, or beyond the funding, for Finance', function () {
    [$upline] = sponsorLine(2);
    readyToBePaid($upline, 'upline@example.com');
    $this->travel(14)->days();
    fundAutoPayouts(1_000_000);
    $owner = owner();
    $this->actingAs($owner)->post('/admin/payouts/auto', ['enabled' => true, 'paused' => false, 'frequency' => 'monthly', 'day_of_month' => 1, 'weekday' => 5, 'auto_limit_cents' => 10000, 'reason' => 'Lower limit for launch', 'code' => smsCodeFor($owner)]);

    travelToPayoutDay();
    $this->artisan('cng:daily')->assertSuccessful();

    expect(PayoutBatch::query()->where('automatic', true)->exists())->toBeFalse();
    $draft = PayoutBatch::query()->where('status', PayoutBatch::DRAFT)->where('automatic', false)->sole();
    expect($draft->payouts()->pluck('member_id')->all())->toBe([$upline->id]);
    Notification::assertNotSentTo($upline->user, PayoutUpdate::class);
});

it('pays nothing automatically while paused, or before Finance records funding', function () {
    [$upline] = sponsorLine(2);
    readyToBePaid($upline, 'upline@example.com');
    $this->travel(14)->days();

    travelToPayoutDay();
    $this->artisan('cng:daily')->assertSuccessful();
    expect(PayoutBatch::query()->where('automatic', true)->exists())->toBeFalse(); // no funding

    $owner = owner();
    fundAutoPayouts(50000);
    $this->actingAs($owner)->post('/admin/payouts/auto', ['enabled' => true, 'paused' => true, 'frequency' => 'monthly', 'day_of_month' => 1, 'weekday' => 5, 'auto_limit_cents' => 250000, 'reason' => 'Pause for audit', 'code' => smsCodeFor($owner)]);
    $this->travelTo(app(AutoPayoutSettings::class)->nextRunOn(app(PlatformClock::class)->today()->addDay())->setTime(10, 0));
    $this->artisan('cng:daily')->assertSuccessful();

    expect(PayoutBatch::query()->where('automatic', true)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'payouts.funded')->value('reason'))->toBe('Funding reference WIRE-24');
});

it('shows the member the next payout date, an estimate, and what would stop it', function () {
    [$upline] = sponsorLine(2);
    $this->travel(14)->days(); // released before the next payout day

    $this->actingAs($upline->user)->get('/wallet')->assertInertia(fn (Assert $p) => $p
        ->where('nextPayout.on', app(AutoPayoutSettings::class)->nextRunOn(app(PlatformClock::class)->today())->toDateString())
        ->where('nextPayout.estimatedCents', 13333)
        ->where('nextPayout.notes', fn ($notes) => collect($notes)->contains('W-9 / W-8BEN not approved')));

    readyToBePaid($upline, 'upline@example.com');
    $this->get('/wallet')->assertInertia(fn (Assert $p) => $p->where('nextPayout.notes', []));
});

it('shows the automatic payout settings on A7', function () {
    $this->actingAs(owner())->get('/admin/payouts')->assertInertia(fn (Assert $p) => $p
        ->where('auto.frequency', 'monthly')->where('auto.day_of_month', 1)->where('auto.funded_cents', 0)->has('auto.nextRunOn'));
});

it('runs Paymenture payouts automatically once its API documents arrive')->todo();
it('uses the payout day, frequency and automatic limit confirmed by CNG')->todo();
