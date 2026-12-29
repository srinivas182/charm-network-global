<?php

use App\Domain\Help\HelpArticle;
use App\Domain\Help\HelpSearch;
use App\Domain\Help\ImportZendeskHelp;
use App\Domain\Help\ZendeskHelpImport;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 29f · Zendesk Help Center articles imported into the help center for the help assistant.
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
    app(IntegrationVault::class)->save(Provider::Zendesk, Mode::Sandbox, ['subdomain' => 'charmnetwork', 'client_id' => 'cng_platform', 'client_secret' => 'zd-secret'], owner());
});

function zdArticle(int $id, string $title, string $body, string $updated = '2026-12-01T10:00:00Z', array $extra = []): array
{
    return array_merge(['id' => $id, 'title' => $title, 'body' => $body, 'html_url' => "https://charmnetwork.zendesk.com/hc/articles/{$id}", 'label_names' => ['payouts'],
        'updated_at' => $updated, 'draft' => false], $extra);
}

function zdFake(array $en, array $es = []): void
{
    $first = ! isset($GLOBALS['zd_articles']);
    $GLOBALS['zd_articles'] = ['en-us' => $en, 'es' => $es];
    if (! $first && ($GLOBALS['zd_faked'] ?? null) === spl_object_id(test())) {
        return; // the fake below reads the latest articles
    }
    $GLOBALS['zd_faked'] = spl_object_id(test());
    Http::fake([
        'charmnetwork.zendesk.com/oauth/tokens' => Http::response(['access_token' => 'zd-token', 'expires_in' => 1800]),
        'charmnetwork.zendesk.com/api/v2/help_center/*' => function ($request) {
            $locale = str_contains($request->url(), '/help_center/es/') ? 'es' : 'en-us';

            return Http::response(['articles' => $GLOBALS['zd_articles'][$locale], 'meta' => ['has_more' => false]]);
        },
    ]);
}

it('imports English and Spanish Help Center articles as hidden help articles, as plain text, skipping drafts', function () {
    zdFake([
        zdArticle(101, 'When are commissions paid?', '<p>Commissions are released <strong>13 days</strong> after the purchase.</p><ul><li>Books</li><li>Clothing</li></ul>'),
        zdArticle(102, 'Draft article', '<p>Not ready</p>', extra: ['draft' => true]),
    ], [zdArticle(101, '¿Cuándo se pagan las comisiones?', '<p>Las comisiones se liberan 13 días después.</p>')]);

    $result = app(ZendeskHelpImport::class)->run(owner());

    $article = HelpArticle::query()->where('external_id', 101)->sole();
    expect($result)->toMatchArray(['found' => 1, 'created' => 1])
        ->and($article->source)->toBe('zendesk')
        ->and($article->published)->toBeFalse()
        ->and($article->topic)->toBe('money')
        ->and($article->title)->toBe(['en' => 'When are commissions paid?', 'es' => '¿Cuándo se pagan las comisiones?'])
        ->and($article->body['en'])->toBe("Commissions are released 13 days after the purchase.\n\n• Books\n• Clothing")
        ->and($article->keywords['en'])->toBe(['payouts'])
        ->and(HelpArticle::query()->where('external_id', 102)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'help.zendesk_import')->exists())->toBeTrue();

    // Once CNG publishes it, the help assistant answers from it.
    $article->forceFill(['published' => true])->save();
    expect(collect(app(HelpSearch::class)->find('when are my commissions paid', 'en'))->map(fn (array $r): string => $r['article']->slug))->toContain($article->slug);
});

it('updates articles Zendesk changed, but never overwrites one staff edited here', function () {
    zdFake([zdArticle(201, 'Shipping times', '<p>Books ship in 5 days.</p>'), zdArticle(202, 'Your account', '<p>Change your password on Security.</p>')]);
    app(ZendeskHelpImport::class)->run();

    $edited = HelpArticle::query()->where('external_id', 202)->sole();
    $this->actingAs(owner())->put("/admin/help/articles/{$edited->id}", [
        'topic' => 'account', 'title' => ['en' => 'Your account', 'es' => ''], 'body' => ['en' => 'Our own wording.', 'es' => ''], 'keywords' => ['en' => '', 'es' => ''],
    ])->assertSessionHasNoErrors();

    zdFake([zdArticle(201, 'Shipping times', '<p>Books ship in 3 days.</p>', '2026-12-20T10:00:00Z'), zdArticle(202, 'Your account', '<p>New Zendesk text.</p>', '2026-12-20T10:00:00Z')]);
    $result = app(ZendeskHelpImport::class)->run();

    expect($result)->toMatchArray(['updated' => 1, 'changedInZendesk' => 1])
        ->and(HelpArticle::query()->where('external_id', 201)->value('body')['en'])->toBe('Books ship in 3 days.')
        ->and($edited->fresh()->body['en'])->toBe('Our own wording.')
        ->and($edited->fresh()->changed_in_zendesk)->toBeTrue();
});

it('hides a published article when a Zendesk update has wording the claim checker flags', function () {
    zdFake([zdArticle(301, 'Getting started', '<p>Welcome to CNG.</p>')]);
    app(ZendeskHelpImport::class)->run();
    HelpArticle::query()->where('external_id', 301)->update(['published' => true]);

    zdFake([zdArticle(301, 'Getting started', '<p>Quit your job and earn six figures from home.</p>', '2026-12-21T10:00:00Z')]);
    expect(app(ZendeskHelpImport::class)->run()['unpublished'])->toBe(1)
        ->and(HelpArticle::query()->where('external_id', 301)->value('published'))->toBeFalse();
});

it('lets staff start an import from A23 and shows the last import', function () {
    Bus::fake([ImportZendeskHelp::class]);

    $this->actingAs(owner())->post('/admin/help/zendesk-import')->assertSessionHasNoErrors();
    Bus::assertDispatched(ImportZendeskHelp::class);

    $this->get('/admin/help')->assertInertia(fn (Assert $p) => $p->where('zendesk.connected', true)->etc());
    $this->artisan('cng:zendesk-help-import')->assertSuccessful();
});
