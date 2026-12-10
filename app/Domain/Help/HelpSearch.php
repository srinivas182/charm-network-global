<?php

declare(strict_types=1);

namespace App\Domain\Help;

/**
 * Finds published help articles for a question: keywords count most, then the title,
 * then the body, in the member's language and in English.
 */
final class HelpSearch
{
    /** A result at or above this score is a confident match. */
    public const CONFIDENT = 4;

    /** @return list<array{article: HelpArticle, score: int}> */
    public function find(string $question, string $locale, int $limit = 3): array
    {
        $words = HelpText::words($question);
        if ($words === []) {
            return [];
        }

        $results = [];
        foreach (HelpArticle::query()->where('published', true)->orderBy('sort')->get() as $article) {
            $score = 0;
            $keywords = array_unique(array_merge($article->keywords[$locale] ?? [], $article->keywords['en'] ?? []));
            $title = HelpText::words($article->titleIn($locale).' '.$article->titleIn('en'));
            $body = HelpText::words($article->bodyIn($locale));
            $phrase = HelpText::normal($question);

            foreach ($keywords as $keyword) {
                $k = HelpText::normal($keyword);
                if ($k !== '' && preg_match('/\b'.preg_quote($k, '/').'/', $phrase) === 1) {
                    $score += 3;
                }
            }
            foreach ($words as $word) {
                if (strlen($word) < 3) {
                    continue;
                }
                $score += in_array($word, $title, true) ? 2 : 0;
                $score += in_array($word, $body, true) ? 1 : 0;
            }

            if ($score > 0) {
                $results[] = ['article' => $article, 'score' => $score];
            }
        }

        usort($results, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $limit);
    }
}
