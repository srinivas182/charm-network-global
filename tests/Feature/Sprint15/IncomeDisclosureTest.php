<?php

use App\Domain\Disclosure\DisclosureBuilder;
use App\Domain\Disclosure\EarningsStats;
use App\Domain\Disclosure\IncomeDisclosure;
use App\Domain\Disclosure\IncomeDisclosures;
use App\Domain\Enrollment\AgreementRecorder;
use App\Domain\Members\Member;
use App\Models\User;
use App\Support\Clock\PlatformClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function todayNy(): string
{
    return app(PlatformClock::class)->today()->toDateString();
}

/** Builds a draft covering the last month up to today. */
function draftStatement(bool $purchases = true): IncomeDisclosure
{
    return app(IncomeDisclosures::class)->create('Test year', app(PlatformClock::class)->today()->subDays(30)->toDateString(), todayNy(), $purchases, owner());
}

it('computes medians, percentiles and averages in whole cents', function () {
    $s = EarningsStats::of([0, 0, 100, 300, 1000, -50], [500, 500, 500, 500, 500, 500]);

    expect($s['members'])->toBe(6)
        ->and($s['earners'])->toBe(3)->and($s['earners_bp'])->toBe(5000)
        ->and($s['median'])->toBe(50)          // (0 + 100) / 2
        ->and($s['p25'])->toBe(0)->and($s['p75'])->toBe(300)
        ->and($s['min'])->toBe(-50)->and($s['max'])->toBe(1000)
        ->and($s['average'])->toBe(225)        // 1350 / 6
        ->and($s['purchases_average'])->toBe(500)
        ->and($s['net_median'])->toBe(-450)
        ->and(EarningsStats::of([], []))->toMatchArray(['members' => 0, 'median' => 0])
        ->and(EarningsStats::median([1, 2]))->toBe(1)
        ->and(EarningsStats::median([-3, -2]))->toBe(-3); // rounds down, never up
});

it('counts every member from the ledger, including those who earned nothing, and leaves out the company account', function () {
    $line = sponsorLine(12); // each buys a Books Package; uplines earn
    $f = app(DisclosureBuilder::class)->build(app(PlatformClock::class)->today()->subDays(3)->toDateString(), todayNy(), true);

    $members = Member::query()->whereNotNull('sponsor_id')->whereNotNull('activated_at')->count();
    $earned = (int) DB::table('commission_entries')->whereIn('kind', ['books', 'clothing', 'reversal'])->where('member_id', '!=', 3333)->sum('net_cents');
    $paid = (int) DB::table('orders')->where('status', 'paid')->whereIn('member_id', collect($line)->pluck('id'))->sum('total_cents');

    expect($f['population'])->toBe($members)
        ->and($f['overall']['total'])->toBe($earned)
        ->and($f['overall']['earners'])->toBeLessThan($members) // the newest member earned nothing and still counts
        ->and($f['overall']['purchases_average'])->toBe(intdiv($paid, $members))
        ->and($f['overall']['suppressed'])->toBeFalse();
});

it('combines groups smaller than ten so no one can be identified', function () {
    sponsorLine(12);
    $f = app(DisclosureBuilder::class)->build(app(PlatformClock::class)->today()->subDays(3)->toDateString(), todayNy(), false);

    foreach ($f['sections'] as $section) {
        foreach ($section['rows'] as $row) {
            expect($row['members'])->toBeGreaterThanOrEqual(10);
        }
        expect(array_sum(array_column($section['rows'], 'members')))->toBe($f['population']);
    }
});

it('hides every amount when there are too few members', function () {
    sponsorLine(3);
    $f = app(DisclosureBuilder::class)->build(app(PlatformClock::class)->today()->subDays(3)->toDateString(), todayNy(), true);

    expect($f['suppressed'])->toBeTrue()
        ->and($f['overall']['median'])->toBeNull()->and($f['overall']['max'])->toBeNull()
        ->and($f['sections'][0]['rows'][0]['suppressed'])->toBeTrue();
});

it('refuses to publish until counsel wording is in and the period is over, then freezes the figures', function () {
    sponsorLine(2);
    $draft = draftStatement();
    $service = app(IncomeDisclosures::class);

    expect(fn () => $service->publish($draft, 'Annual statement', owner()))->toThrow(InvalidArgumentException::class, 'counsel');

    $service->updateText($draft, str_replace(IncomeDisclosure::COUNSEL_MARKER, 'Approved by counsel.', $draft->statement_text), 'Counsel approved', owner());
    expect(fn () => $service->publish($draft->fresh(), 'Annual statement', owner()))->toThrow(InvalidArgumentException::class, 'not ended');

    $this->travel(2)->days();
    $service->rebuild($draft->fresh(), owner());
    $service->publish($draft->fresh(), 'Annual statement approved', owner());

    $published = $draft->fresh();
    expect($published->status)->toBe(IncomeDisclosure::PUBLISHED)->and($published->version)->toBe('IDS-Test-year-v1')
        ->and(IncomeDisclosure::current()?->is($published))->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'income_disclosure.published')->value('reason'))->toBe('Annual statement approved')
        ->and(fn () => $service->rebuild($published, owner()))->toThrow(InvalidArgumentException::class);

    // A new member confirms the version that was published.
    $user = User::factory()->create();
    app(AgreementRecorder::class)->recordJoin($user, false, []);
    expect(DB::table('agreement_acceptances')->where('user_id', $user->id)->where('document', 'income_disclosure')->value('version'))->toBe('IDS-Test-year-v1');

    // A second publication supersedes the first, which stays online.
    $second = draftStatement();
    $service->updateText($second, 'Approved wording for the second statement, long enough to pass validation.', 'Counsel approved', owner());
    $this->travel(2)->days();
    $service->rebuild($second->fresh(), owner());
    $service->publish($second->fresh(), 'Corrected statement', owner());
    expect($published->fresh()->status)->toBe(IncomeDisclosure::SUPERSEDED)->and($second->fresh()->version)->toBe('IDS-Test-year-v2');

    $this->get('/income-disclosure')->assertOk()->assertInertia(fn ($p) => $p->component('income-disclosure')->where('statement.version', 'IDS-Test-year-v2')->where('isCurrent', true));
    $this->get('/income-disclosure/IDS-Test-year-v1')->assertOk()->assertInertia(fn ($p) => $p->where('isCurrent', false));
    $this->get('/income-disclosure/IDS-Test-year-v2/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get('/income-disclosure/IDS-Nope-v1/pdf')->assertNotFound();
});

it('shows a friendly page before anything is published, and drafts are never public', function () {
    $draft = draftStatement();
    $this->get('/income-disclosure')->assertOk()->assertInertia(fn ($p) => $p->where('statement', null));
    $this->get('/admin/income-disclosure/'.$draft->id)->assertRedirect();
});

it('lets compliance staff build and publish, and keeps others out', function () {
    $this->actingAs(staff('support'))->get('/admin/income-disclosure')->assertForbidden();

    $c = staff('compliance');
    $this->actingAs($c)->get('/admin/income-disclosure')->assertOk()->assertInertia(fn ($p) => $p->component('admin/income-disclosures'));
    $this->actingAs($c)->post('/admin/income-disclosure', ['label' => '2026', 'start' => '2026-01-01', 'end' => '2026-12-31', 'include_purchases' => true])
        ->assertRedirect();
    $d = IncomeDisclosure::query()->sole();
    $this->actingAs($c)->get("/admin/income-disclosure/{$d->id}")->assertOk()->assertInertia(fn ($p) => $p->where('disclosure.needsCounsel', true));
    $this->actingAs($c)->post("/admin/income-disclosure/{$d->id}/publish", ['reason' => 'Annual'])->assertSessionHasErrors('publish');
    $this->actingAs($c)->put("/admin/income-disclosure/{$d->id}", ['text' => 'short', 'reason' => 'x'])->assertSessionHasErrors(['text', 'reason']);
    $this->actingAs($c)->delete("/admin/income-disclosure/{$d->id}")->assertRedirect();
    expect(IncomeDisclosure::query()->count())->toBe(0);
});

it('links the statement on the join step and the landing page', function () {
    expect(file_get_contents(resource_path('js/pages/join/plan.tsx')))->toContain("href: '/income-disclosure'")
        ->and(file_get_contents(resource_path('js/components/cng/cms/blocks.tsx')))->toContain('href="/income-disclosure"')
        ->and(file_get_contents(resource_path('js/pages/share.tsx')))->toContain('href="/income-disclosure"');
});

it('uses the wording approved by CNG counsel')->todo();
