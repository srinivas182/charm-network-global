<?php

declare(strict_types=1);

namespace App\Domain\Help;

use App\Domain\Sites\ClaimChecker;
use App\Domain\Support\ZendeskClient;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sprint 29f · Imports CNG's Zendesk Help Center articles into the help center, so the help assistant (and its AI
 * agent) answers members from them (William, 27 Dec 2026: "ZENDESK integration? Questions should be imported and asked
 * and answered with the AI Agent").
 *
 *  - English (en-us) and Spanish (es) versions of each article become one help article.
 *  - New articles arrive unpublished, for CNG to read before members see them (Zendesk text may be old or written for
 *    another audience). The claim checker runs on every import; risky wording unpublishes an article.
 *  - Re-imports update articles Zendesk changed, unless staff edited the article here: then it is only marked
 *    "changed in Zendesk" so staff can compare.
 *  - Only articles: customers' tickets and messages are never imported (personal data).
 */
final class ZendeskHelpImport
{
    public const CACHE_KEY = 'zendesk.help_import';

    private const LOCALES = ['en' => 'en-us', 'es' => 'es'];

    public function __construct(private readonly ZendeskClient $zendesk, private readonly ClaimChecker $checker, private readonly AuditLogger $audit) {}

    /** @return array{at: string, found: int, created: int, updated: int, unpublished: int, changedInZendesk: int} */
    public function run(?User $actor = null): array
    {
        $byId = [];
        foreach (self::LOCALES as $lang => $locale) {
            $after = null;
            $pages = 0;
            do {
                $page = $this->zendesk->helpCenterArticles($locale, $after);
                foreach ($page['articles'] as $article) {
                    $id = (int) ($article['id'] ?? 0);
                    if ($id === 0 || ($article['draft'] ?? false) === true) {
                        continue;
                    }
                    $byId[$id][$lang] = $article;
                }
                $after = $page['next'];
            } while ($after !== null && ++$pages < 50);
        }

        $counts = ['created' => 0, 'updated' => 0, 'unpublished' => 0, 'changedInZendesk' => 0];
        foreach ($byId as $id => $versions) {
            $this->upsert($id, $versions, $counts);
        }

        $result = ['at' => now()->toIso8601String(), 'found' => count($byId)] + $counts;
        Cache::forever(self::CACHE_KEY, $result);
        $this->audit->record('help.zendesk_import', 'platform', $actor === null ? 'Daily import' : 'Imported by staff', $result, $actor);

        return $result;
    }

    /** @return array<string, mixed>|null */
    public function latest(): ?array
    {
        $value = Cache::get(self::CACHE_KEY);

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $versions  lang => Zendesk article
     * @param  array{created: int, updated: int, unpublished: int, changedInZendesk: int}  $counts
     */
    private function upsert(int $id, array $versions, array &$counts): void
    {
        $main = $versions['en'] ?? reset($versions);
        $stamps = array_map(fn (array $v): string => (string) ($v['updated_at'] ?? ''), $versions);
        $updatedAt = $this->time($stamps === [] ? '' : max($stamps));
        $title = ['en' => self::clip((string) ($versions['en']['title'] ?? $main['title'] ?? ''), 120), 'es' => self::clip((string) ($versions['es']['title'] ?? ''), 120)];
        $body = ['en' => self::text((string) ($versions['en']['body'] ?? $main['body'] ?? '')), 'es' => self::text((string) ($versions['es']['body'] ?? ''))];

        if ($title['en'] === '' || $body['en'] === '') {
            return; // nothing a member could read
        }

        $labels = array_slice(array_values(array_filter(array_map(fn ($l): string => is_string($l) ? mb_substr(trim($l), 0, 40) : '', (array) ($main['label_names'] ?? [])))), 0, 20);
        $values = ['title' => $title, 'body' => $body, 'keywords' => ['en' => $labels, 'es' => $labels]];
        $url = is_string($main['html_url'] ?? null) && str_starts_with($main['html_url'], 'https://') ? mb_substr($main['html_url'], 0, 500) : null;

        $article = HelpArticle::query()->where('external_id', $id)->first();

        if ($article === null) {
            $base = 'zd-'.(Str::slug(Str::limit($title['en'], 50, '')) ?: (string) $id);
            $slug = $base;
            for ($i = 2; HelpArticle::query()->where('slug', $slug)->exists(); $i++) {
                $slug = $base.'-'.$i;
            }
            HelpArticle::query()->forceCreate($values + [
                'slug' => $slug, 'topic' => self::topic($title['en'].' '.$body['en']), 'screen' => null, 'published' => false,
                'sort' => (int) HelpArticle::query()->max('sort') + 1, 'source' => 'zendesk', 'external_id' => $id, 'external_url' => $url,
                'external_updated_at' => $updatedAt,
            ]);
            $counts['created']++;

            return;
        }

        if ($updatedAt === null || ($article->external_updated_at !== null && ! $updatedAt->greaterThan($article->external_updated_at))) {
            return; // unchanged in Zendesk
        }

        if ($article->edited_locally) {
            $article->forceFill(['changed_in_zendesk' => true, 'external_updated_at' => $updatedAt])->save();
            $counts['changedInZendesk']++;

            return;
        }

        $flags = $this->checker->check(['title_en' => $title['en'], 'title_es' => $title['es'], 'body_en' => $body['en'], 'body_es' => $body['es']]);
        $unpublish = $flags !== [] && $article->published;
        $article->forceFill($values + ['external_url' => $url, 'external_updated_at' => $updatedAt] + ($unpublish ? ['published' => false] : []))->save();
        $counts['updated']++;

        if ($unpublish) {
            $counts['unpublished']++;
            $this->audit->record('help.article_unpublished', $article, 'Zendesk update has wording the checker flags', ['slug' => $article->slug, 'flags' => count($flags)]);
        }
    }

    /** Zendesk article HTML → plain text with paragraphs and bullet points. */
    public static function text(string $html): string
    {
        $html = (string) preg_replace('#<(script|style)[^>]*>.*?</\1>#is', '', $html);
        $html = (string) preg_replace('#<li[^>]*>#i', "\n• ", $html);
        $html = (string) preg_replace('#<br\s*/?>|</(p|div|h[1-6]|tr|blockquote)>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/[^\P{C}\n]/u', '', $text);
        $text = (string) preg_replace("/[ \t]+/", ' ', $text);
        $text = (string) preg_replace("/ *\n */", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return self::clip(trim($text), 4000);
    }

    private static function clip(string $text, int $max): string
    {
        return mb_substr(trim($text), 0, $max);
    }

    /** A first guess at the topic; staff can change it. */
    private static function topic(string $text): string
    {
        $words = ' '.HelpText::normal($text).' ';
        $match = fn (array $keys): bool => array_filter($keys, fn (string $k): bool => str_contains($words, " {$k}")) !== [];

        return match (true) {
            $match(['commission', 'payout', 'wallet', 'paymenture', 'withdraw', 'bonus', '1099']) => 'money',
            $match(['book', 'auto-ship', 'autoship', 'shipping', 'lulu']) => 'books',
            $match(['team', 'sponsor', 'link', 'share', 'website', 'downline']) => 'team',
            $match(['password', 'account', 'privacy', 'email', 'phone', 'security', 'login', 'sign in']) => 'account',
            default => 'getting_started',
        };
    }

    private function time(string $value): ?CarbonImmutable
    {
        try {
            return $value === '' ? null : CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
