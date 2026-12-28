<?php

use App\Domain\Commerce\AutoshipTerms;
use App\Domain\Help\HelpArticle;
use App\Domain\Members\Member;
use App\Models\User;
use App\Notifications\AutoshipConfirmed;
use App\Notifications\AutoshipUpcoming;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('requires the auto-ship terms to be agreed when joining with auto-ship', function () {
    joinToStepFour();

    $this->post('/join/books/pay', joinPayment(['autoship_terms' => false]))->assertSessionHasErrors('autoship_terms');
    expect(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse();

    // A one-time purchase needs no auto-ship consent.
    $this->post('/join/books/pay', joinPayment(['autoship' => false, 'autoship_terms' => false]))->assertRedirect('/join/done');
});

it('records the terms version and sends a confirmation email the member can keep', function () {
    joinToStepFour();
    $this->post('/join/books/pay', joinPayment())->assertRedirect('/join/done');

    $member = User::query()->where('email', 'ana@example.com')->firstOrFail()->member;
    $subscription = $member->subscription;

    expect($subscription->terms_version)->toBe(AutoshipTerms::VERSION)
        ->and($subscription->terms_accepted_at)->not->toBeNull();

    Notification::assertSentTo($member->user, AutoshipConfirmed::class, function (AutoshipConfirmed $n) use ($member) {
        $mail = implode("\n", $n->toMail($member->user)->introLines + $n->toMail($member->user)->outroLines);

        return $n->terms['priceCents'] === 19999
            && $n->terms['cycleDays'] === 30
            && str_contains($mail, 'every 30 days')
            && str_contains($mail, 'one click any time before your next charge') // 25b wording
            && str_contains($mail, 'not required to join, earn commissions, or advance in rank')
            && str_contains($mail, 'We email you 3 days before every charge');
    });
});

it('asks for consent when an existing member turns auto-ship on', function () {
    $member = activeMember(autoship: false);

    $this->actingAs($member->user)->post('/books/buy', [
        'ship_to' => shipToUs(), 'checkout_key' => (string) Str::uuid(), 'use_saved_card' => true, 'autoship' => true, 'certify_retail_customer' => true,
    ])->assertSessionHasErrors('autoship_terms');

    $this->post('/books/buy', [
        'ship_to' => shipToUs(), 'checkout_key' => (string) Str::uuid(), 'use_saved_card' => true, 'autoship' => true, 'certify_retail_customer' => true, 'autoship_terms' => true,
    ])->assertSessionHasNoErrors();

    expect($member->fresh()->subscription->terms_version)->toBe(AutoshipTerms::VERSION);
    Notification::assertSentTo($member->user, AutoshipConfirmed::class);
});

it('shows the terms from the live plan on the join and Books pages', function () {
    joinToStepFour();
    $this->get('/join/books')->assertInertia(fn ($page) => $page->where('autoshipTerms.priceCents', 19999)->where('autoshipTerms.reminderDays', 3)->where('autoshipTerms.retryDays', [2, 5]));

    $member = activeMember();
    $this->actingAs($member->user)->get('/books')->assertInertia(fn ($page) => $page->where('autoshipTerms.cycleDays', 30)->where('autoshipTerms.version', AutoshipTerms::VERSION));
});

it('still reminds the member 3 days before each charge', function () {
    $member = activeMember();
    $this->travelTo($member->subscription->next_charge_on->subDays(3)->setTime(9, 0));
    $this->artisan('cng:daily')->assertSuccessful();

    Notification::assertSentTo($member->user, AutoshipUpcoming::class);
    expect($member->fresh()->status)->toBe(Member::STATUS_ACTIVE);
});

it('adds the "How Books and auto-ship work" help article in English and Spanish', function () {
    $article = HelpArticle::query()->where('slug', 'how-books-and-autoship-work')->firstOrFail();

    expect($article->title['en'])->toBe('How Books and auto-ship work')
        ->and($article->title['es'])->not->toBe('')
        ->and($article->body['en'])->toContain('cancel');
});

it('needs CNG and counsel to approve the auto-ship wording')->todo();
