<?php

use App\Domain\Help\HelpArticle;
use App\Domain\Help\HelpMessage;
use App\Domain\Help\HelpStarter;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Privacy\DataExporter;
use App\Domain\Support\SupportTicket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    installPlatform();
    Notification::fake();
    app(HelpStarter::class)->install();
});

function askHelp($member, string $question, string $locale = 'en'): array
{
    $member->user->forceFill(['locale' => $locale])->save();

    return test()->actingAs($member->user)->postJson('/help/ask', ['question' => $question])->assertOk()->json('messages');
}

function turnOnAi(string $reply): void
{
    app(IntegrationVault::class)->save(Provider::Ai, Mode::Sandbox, ['api_key' => 'sk-ant-test', 'model' => 'claude-haiku-5-5', 'monthly_limit' => '5000'], owner());
    $GLOBALS['aiReply'] = $reply;
    Http::fake(['api.anthropic.com/*' => fn () => Http::response(['content' => [['type' => 'text', 'text' => $GLOBALS['aiReply']]]])]);
}

it('answers questions about the member\'s own account from their records, in their language', function () {
    $m = activeMember();

    $money = collect(askHelp($m, 'When will my commissions be paid?'))->last();
    expect($money['source'])->toBe('fact')->and($money['body'])->toContain('13-day hold')->toContain('Before you can be paid')
        ->and($money['link']['url'])->toBe(route('member.wallet'));

    $cycle = collect(askHelp($m, 'When does my cycle reset?'))->last();
    expect($cycle['body'])->toContain('day 1 of 30')->toContain('active for it');

    $es = collect(askHelp($m, '¿Cuándo se reinicia mi ciclo?', 'es'))->last();
    expect($es['body'])->toContain('día 1 de 30')->and($es['link']['label'])->toBe('Panel');

    $order = collect(askHelp($m, 'Where is my book?'))->last();
    expect($order['body'])->toContain('Your latest Books order is CNG-');
    expect(collect(askHelp($m, 'is my auto-ship on?'))->last()['body'])->toContain('Auto-ship is on');
});

it('never answers what someone could earn, in English or Spanish', function () {
    $m = activeMember();
    foreach (['How much money can I make a month?', 'What is the average income?', 'Can I quit my job with this?'] as $q) {
        $a = collect(askHelp($m, $q))->last();
        expect($a['source'])->toBe('refusal')->and($a['body'])->not->toMatch('/\$\s?\d/')->and($a['link']['url'])->toBe(route('income-disclosure'));
    }
    expect(collect(askHelp($m, '¿Cuánto puedo ganar?', 'es'))->last()['source'])->toBe('refusal');
});

it('finds help articles, falls back honestly, and lists what it could not answer for staff without names', function () {
    $m = activeMember();
    $a = collect(askHelp($m, 'How do I change my password?'))->last();
    expect($a['source'])->toBe('article')->and($a['article'])->toBe('privacy-data-and-messages');

    $none = collect(askHelp($m, 'Do you sell gift cards for birthdays?'))->last();
    expect($none['source'])->toBe('fallback');
    askHelp(activeMember(), 'Do you sell gift cards for birthdays?');

    $this->actingAs($m->user)->postJson("/help/messages/{$a['id']}/feedback", ['helpful' => false])->assertOk();
    expect(HelpArticle::query()->where('slug', 'privacy-data-and-messages')->value('unhelpful'))->toBe(1);

    $this->actingAs(staff('finance'))->get('/admin/help')->assertForbidden();
    $this->actingAs(staff('support'))->get('/admin/help?tab=questions')->assertOk()->assertInertia(fn ($p) => $p->component('admin/help')
        ->has('unanswered', 2)->where('unanswered.0.question', 'Do you sell gift cards for birthdays?')->where('unanswered.0.times', 2)->missing('unanswered.0.member')
        ->where('stats.unanswered', 2)->where('stats.aiOn', false));
});

it('words other answers with AI from approved content, and drops AI answers with claims', function () {
    $m = activeMember();
    turnOnAi('Your sponsor is shown on your dashboard, next to your member ID.');
    $a = collect(askHelp($m, 'Who is my sponsor?'))->last();
    expect($a['source'])->toBe('ai')->and($a['pending'])->toBeFalse()->and($a['body'])->toContain('sponsor is shown');
    Http::assertSent(fn ($r) => str_contains((string) $r['system'], 'Never predict') && str_contains((string) $r['messages'][0]['content'], '"payout_checklist_missing"')
        && ! str_contains((string) $r['messages'][0]['content'], $m->user->email));

    turnOnAi('Many members earn six figures and quit their job!');
    $flagged = collect(askHelp($m, 'Tell me about the community'))->last();
    expect($flagged['source'])->toBeIn(['article', 'fallback'])->and($flagged['body'])->not->toContain('six figures');

    turnOnAi('NO_ANSWER');
    expect(collect(askHelp($m, 'Do you sell gift cards?'))->last()['source'])->toBe('fallback');

    // Account questions never go to AI.
    $sent = count(Http::recorded());
    askHelp($m, 'When does my cycle reset?');
    expect(count(Http::recorded()))->toBe($sent);
});

it('stops using AI once the monthly limit is reached', function () {
    $m = activeMember();
    turnOnAi('A short answer.');
    app(IntegrationVault::class)->save(Provider::Ai, Mode::Sandbox, ['api_key' => 'sk-ant-test', 'model' => 'claude-haiku-5-5', 'monthly_limit' => '1'], owner());
    expect(collect(askHelp($m, 'Who is my sponsor?'))->last()['source'])->toBe('ai');
    expect(collect(askHelp($m, 'Who is my sponsor again?'))->last()['source'])->not->toBe('ai');
});

it('hands the conversation to a person as a support ticket', function () {
    $m = activeMember();
    askHelp($m, 'Where is my book?');
    $this->actingAs($m->user)->postJson('/help/hand-off', ['note' => 'It has been two weeks.'])->assertOk()->assertJsonPath('ticket', fn ($ref) => str_starts_with($ref, 'CNG-T'));
    $ticket = SupportTicket::query()->sole();
    expect($ticket->subject)->toBe('Help assistant: Where is my book?')->and($ticket->body)->toContain('It has been two weeks.')->toContain('Member: Where is my book?')->toContain('Assistant: Your latest Books order');
    $this->actingAs($m->user)->getJson('/help/conversation')->assertJsonPath('messages', []);
});

it('keeps conversations private and limits how fast questions are asked', function () {
    $a = activeMember();
    $b = activeMember();
    $msg = collect(askHelp($a, 'Where is my book?'))->last();
    $this->actingAs($b->user)->postJson("/help/messages/{$msg['id']}/feedback", ['helpful' => true])->assertNotFound();
    $this->actingAs($b->user)->getJson('/help/conversation')->assertJsonPath('messages', []);

    for ($i = 0; $i < 29; $i++) {
        HelpMessage::query()->getQuery(); // keep the loop body cheap
        RateLimiter::hit('help-ask:'.$a->id, 3600);
    }
    $this->actingAs($a->user)->postJson('/help/ask', ['question' => 'One more question'])->assertStatus(422);

    expect(app(DataExporter::class)->export($a->user)['help_assistant'])->not->toBeEmpty();
});

it('lets staff write, publish and hide articles, audited and checked for claims', function () {
    $s = staff('support');
    $this->actingAs($s)->post('/admin/help/articles', ['topic' => 'books', 'title' => ['en' => 'Gift a book', 'es' => 'Regalar un libro'], 'body' => ['en' => 'Earn six figures by gifting books.', 'es' => ''], 'keywords' => ['en' => 'gift, present', 'es' => 'regalo'], 'screen' => 'member.books'])
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'six figures'));
    $article = HelpArticle::query()->where('slug', 'gift-a-book')->sole();
    expect($article->published)->toBeFalse()->and($article->keywords['en'])->toBe(['gift', 'present']);

    $m = activeMember();
    expect(collect(askHelp($m, 'Can I gift a book as a present?'))->last()['article'])->not->toBe('gift-a-book');

    $this->actingAs($s)->put("/admin/help/articles/{$article->id}/publish", ['published' => true, 'reason' => 'Reviewed wording'])->assertRedirect();
    expect(collect(askHelp($m, 'Can I gift a book as a present?'))->last()['article'])->toBe('gift-a-book');
    expect(DB::table('audit_logs')->whereIn('action', ['help.article_created', 'help.article_published'])->count())->toBe(2);
});

it('shows the help center and articles in the member\'s language', function () {
    $m = activeMember();
    $this->actingAs($m->user)->get('/help')->assertOk()->assertInertia(fn ($p) => $p->component('help')->has('topics', 5));
    $m->user->forceFill(['locale' => 'es'])->save();
    $this->actingAs($m->user)->getJson('/help/articles/where-is-my-book')->assertJsonPath('title', '¿Dónde está mi libro?');
    $this->actingAs($m->user)->getJson('/help/search?q=tracking')->assertJsonPath('results.0.slug', 'where-is-my-book');
});

it('uses the help article wording confirmed by CNG')->todo();
