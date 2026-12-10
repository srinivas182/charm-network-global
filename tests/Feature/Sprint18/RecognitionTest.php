<?php

use App\Domain\Academy\Academy;
use App\Domain\Academy\AcademyStarter;
use App\Domain\Academy\Course;
use App\Domain\Members\Member;
use App\Domain\Recognition\Recognition;
use App\Domain\Recognition\RecognitionSettings;
use App\Domain\Recognition\TeamHealth;
use App\Notifications\BadgeEarned;
use App\Notifications\TeamNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    app(AcademyStarter::class)->install();
    Notification::fake();
});

function badgesOf(Member $m): array
{
    return DB::table('member_badges')->where('member_id', $m->id)->orderBy('badge')->pluck('badge')->all();
}

/** Completes a whole course for a member directly. */
function completeCourse(Member $m, string $slug): void
{
    $course = Course::query()->with('lessons')->where('slug', $slug)->sole();
    foreach ($course->lessons as $lesson) {
        $lesson->hasQuiz()
            ? app(Academy::class)->answer($m, $lesson, array_map(fn ($q) => $q['answer'], $lesson->quiz))
            : app(Academy::class)->complete($m, $lesson);
    }
}

/** Asserts a payload carries no money, contact details or ranks. */
function assertNoMoney(array $payload): void
{
    $json = json_encode($payload);
    expect($json)->not->toContain('$')->not->toMatch('/cents|amount|email|phone|cp_rank|"rank"/i');
}

it('awards badges for buying, keeping auto-ship, learning, retail and a website, and alerts the member', function () {
    $m = activeMember();
    expect(badgesOf($m))->toBe(['first_books']); // awarded right after the paid Books order
    Notification::assertNotSentTo($m->user, BadgeEarned::class); // the order confirmation already covers it

    completeCourse($m, 'first-7-days');
    DB::table('retail_sales')->insert(['member_id' => $m->id, 'sold_on' => today(), 'customer_name' => 'Aunt May', 'items' => 'Book', 'amount_cents' => 2000,
        'payment_method' => 'cash', 'created_at' => now(), 'updated_at' => now()]);
    $cycle = $m->openCycle();
    foreach ([1, 2, 3] as $i) {
        DB::table('member_cycles')->insert(['member_id' => $m->id, 'number' => 100 + $i, 'starts_on' => now()->subDays(30 * (4 - $i))->toDateString(),
            'ends_on' => now()->subDays(30 * (3 - $i))->toDateString(), 'books_order_id' => $cycle->books_order_id, 'clothing_cents' => 0, 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }
    app(Recognition::class)->evaluate($m->fresh());

    Notification::assertSentTo($m->user, BadgeEarned::class, fn ($n) => $n->badge === 'Finished “Your first 7 days”');
    expect(badgesOf($m))->toBe(['academy:first-7-days', 'autoship_3', 'first_books', 'first_retail'])
        ->and(app(Recognition::class)->evaluate($m->fresh()))->toBe([]); // each badge once
});

it('gives a sponsor the "Helping hand" badge when three people they enrolled finish their first course', function () {
    $leader = activeMember();
    $new = [activeMember($leader), activeMember($leader), activeMember($leader)];
    foreach ($new as $n) {
        completeCourse($n, 'first-7-days');
    }

    expect(badgesOf($leader))->toContain('mentor_3');
});

it('shows celebrations from up to five levels of the team, with no money anywhere', function () {
    $line = sponsorLine(7);
    $leader = $line[0];

    $feed = app(Recognition::class)->teamFeed($leader, 'en');
    $ids = array_unique(array_column($feed, 'memberId'));
    sort($ids);
    expect($ids)->toBe(array_slice(array_map(fn ($m) => $m->id, $line), 0, 6)) // leader + 5 levels, not the 6th level down
        ->and(collect($feed)->firstWhere('mine', true)['label'])->toBe('First Books Package');
    assertNoMoney($feed);

    $this->actingAs($leader->user)->get('/celebrations')->assertOk()->assertInertia(fn ($p) => $p->component('celebrations')->has('team', 6)->where('wall', null));
    $this->actingAs($leader->user)->get('/dashboard')->assertInertia(fn ($p) => $p->has('celebrations'));
});

it('keeps the company wall off until CNG turns it on, and shows only members who chose to appear', function () {
    $a = activeMember(null, true, 'fake-ok', ['name' => 'Maria Lopez Garcia']);
    $b = activeMember(null, true, 'fake-ok', ['name' => 'Private Person']);
    expect(app(Recognition::class)->wall('en'))->toBeNull();

    app(RecognitionSettings::class)->save(true, 'CNG wants a wall', owner());
    $this->actingAs($a->user)->put('/celebrations/wall', ['show' => true])->assertRedirect();

    $wall = app(Recognition::class)->wall('en');
    expect(array_column($wall, 'name'))->toBe(['Maria G.']);
    assertNoMoney($wall);
    expect(DB::table('audit_logs')->where('action', 'recognition.wall_opt_in')->exists())->toBeTrue();

    $this->actingAs($b->user)->get('/celebrations?tab=wall')->assertInertia(fn ($p) => $p->has('wall', 1)->where('wall.0.name', 'Maria G.'));
});

it('lets members congratulate people in their team, and nobody else', function () {
    [$leader, $new] = sponsorLine(2);
    $stranger = activeMember();

    $this->actingAs($leader->user)->post("/celebrations/{$new->id}/congrats")->assertRedirect()->assertSessionHasNoErrors();
    Notification::assertSentTo($new->user, TeamNote::class);
    $this->actingAs($leader->user)->post("/celebrations/{$stranger->id}/congrats")->assertSessionHasErrors('congrats');
});

it('gives leaders a team health summary and today\'s suggestions without private details', function () {
    [$leader, $a, $b] = sponsorLine(3);
    $late = activeMember($leader);
    DB::table('subscriptions')->where('member_id', $a->id)->update(['status' => 'past_due']);
    DB::table('members')->where('id', $late->id)->update(['joined_at' => now()->subDays(10)]);

    $h = app(TeamHealth::class)->for($leader);
    expect($h['size'])->toBe(3)
        ->and($h['counts']['atRisk'])->toBeGreaterThanOrEqual(1)
        ->and($h['trend'])->toHaveCount(6)
        ->and(end($h['trend'])['active'])->toBe(3)
        ->and(array_column($h['suggestions']['autoship_failed'], 'id'))->toContain($a->id)
        ->and(array_column($h['suggestions']['academy'], 'id'))->toBe([$late->id]);
    assertNoMoney($h);

    $this->actingAs($leader->user)->get('/team/health')->assertOk()->assertInertia(fn ($p) => $p->component('team-health')->where('size', 3));
    $this->actingAs($leader->user)->post("/team/{$late->id}/note", ['reason' => 'academy'])->assertSessionHasNoErrors();
    $this->actingAs($leader->user)->get('/team/health')->assertInertia(fn ($p) => $p->where('notedToday', [$late->id]));
});

it('lets compliance staff manage recognition, audited', function () {
    $this->actingAs(staff('support'))->get('/admin/recognition')->assertForbidden();
    $c = staff('compliance');
    $this->actingAs($c)->get('/admin/recognition')->assertOk()->assertInertia(fn ($p) => $p->component('admin/recognition')->has('badges', 8));
    $this->actingAs($c)->put('/admin/recognition', ['company_wall' => true, 'reason' => 'x'])->assertSessionHasErrors('reason');
    $this->actingAs($c)->put('/admin/recognition', ['company_wall' => true, 'reason' => 'Approved by William'])->assertRedirect();
    expect(app(RecognitionSettings::class)->get()['company_wall'])->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'recognition.settings_changed')->value('reason'))->toBe('Approved by William');
});

it('awards badges for everyone in the nightly run', function () {
    $m = activeMember();
    DB::table('member_badges')->delete();
    expect(app(Recognition::class)->evaluateAll())->toBeGreaterThanOrEqual(1)->and(badgesOf($m))->toBe(['first_books']);
});

it('uses the company wall decision from CNG')->todo();

it('filters the team celebrations by kind', function () {
    $m = activeMember();
    completeCourse($m, 'first-7-days');

    $this->actingAs($m->user)->get('/celebrations?show=learning')
        ->assertInertia(fn ($p) => $p->has('team', 1)->where('team.0.badge', 'academy:first-7-days')->where('show', 'learning'));
    $this->actingAs($m->user)->get('/celebrations?show=new')->assertInertia(fn ($p) => $p->has('team', 1)->where('team.0.badge', 'first_books'));
});
