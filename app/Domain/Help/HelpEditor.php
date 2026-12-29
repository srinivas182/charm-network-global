<?php

declare(strict_types=1);

namespace App\Domain\Help;

use App\Domain\Sites\ClaimChecker;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Staff edits to help articles (A23). Every change is audited; wording is checked for claims. */
final class HelpEditor
{
    public function __construct(private readonly AuditLogger $audit, private readonly ClaimChecker $checker) {}

    /**
     * Creates or updates an article. Returns any risky wording found, so staff can see it.
     *
     * @param  array<string, mixed>  $input
     * @return list<array{field: string, category: string, phrase: string}>
     */
    public function save(?HelpArticle $article, array $input, User $actor): array
    {
        $title = self::texts($input['title'] ?? null, 120);
        $body = self::texts($input['body'] ?? null, 4000);
        if ($title['en'] === '' || $body['en'] === '') {
            throw new InvalidArgumentException('Write at least the English title and text.');
        }
        $topic = is_string($input['topic'] ?? null) && array_key_exists($input['topic'], HelpArticle::TOPICS) ? $input['topic'] : throw new InvalidArgumentException('Choose a topic.');
        $screen = is_string($input['screen'] ?? null) && array_key_exists($input['screen'], HelpArticle::SCREENS) ? $input['screen'] : null;
        $keywords = [];
        foreach (['en', 'es'] as $l) {
            $raw = is_string($input['keywords'][$l] ?? null) ? $input['keywords'][$l] : '';
            $keywords[$l] = array_slice(array_values(array_filter(array_map(fn (string $k): string => mb_substr(trim($k), 0, 40), explode(',', $raw)))), 0, 20);
        }

        $values = ['title' => $title, 'body' => $body, 'topic' => $topic, 'screen' => $screen, 'keywords' => $keywords];

        if ($article === null) {
            $base = Str::slug(Str::limit($title['en'], 60, '')) ?: 'article';
            $slug = $base;
            for ($i = 2; HelpArticle::query()->where('slug', $slug)->exists(); $i++) {
                $slug = $base.'-'.$i;
            }
            $article = HelpArticle::query()->create($values + ['slug' => $slug, 'published' => false, 'sort' => (int) HelpArticle::query()->max('sort') + 1]);
            $this->audit->record('help.article_created', $article, 'New help article (unpublished)', ['slug' => $slug], $actor);
        } else {
            // Sprint 29f · an imported Zendesk article edited here is no longer overwritten by imports.
            $article->fill($values)->forceFill($article->source === 'zendesk' ? ['edited_locally' => true, 'changed_in_zendesk' => false] : [])->save();
            $this->audit->record('help.article_updated', $article, 'Help article edited', ['slug' => $article->slug], $actor);
        }

        return $this->checker->check(['title_en' => $title['en'], 'title_es' => $title['es'], 'body_en' => $body['en'], 'body_es' => $body['es']]);
    }

    public function publish(HelpArticle $article, bool $published, string $reason, User $actor): void
    {
        $article->forceFill(['published' => $published])->save();
        $this->audit->record($published ? 'help.article_published' : 'help.article_unpublished', $article, $reason, ['slug' => $article->slug], $actor);
    }

    /** @return array{en: string, es: string} */
    private static function texts(mixed $input, int $max): array
    {
        $in = is_array($input) ? $input : [];
        $out = ['en' => '', 'es' => ''];
        foreach (['en', 'es'] as $l) {
            $out[$l] = mb_substr(trim((string) preg_replace('/[^\P{C}\n]/u', '', is_scalar($in[$l] ?? null) ? (string) $in[$l] : '')), 0, $max);
        }

        return $out;
    }
}
