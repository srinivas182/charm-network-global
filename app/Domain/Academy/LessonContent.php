<?php

declare(strict_types=1);

namespace App\Domain\Academy;

use App\Domain\Sites\SiteContent;
use InvalidArgumentException;

/** Cleans course and lesson input from the editor: known languages, plain text, length limits, safe video links, valid quizzes. */
final class LessonContent
{
    public const LANGUAGES = ['en', 'es'];

    /**
     * @return array<string, string>
     */
    public static function texts(mixed $input, int $max, bool $englishRequired = true, string $what = 'text'): array
    {
        $in = is_array($input) ? $input : [];
        $out = [];
        foreach (self::LANGUAGES as $lang) {
            $value = is_scalar($in[$lang] ?? null) ? (string) $in[$lang] : '';
            $value = preg_replace('/[^\P{C}\n]/u', '', str_replace("\r", '', $value)) ?? '';
            $out[$lang] = mb_substr(trim($value), 0, $max);
        }
        if ($englishRequired && $out['en'] === '') {
            throw new InvalidArgumentException("The English {$what} is required.");
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $input
     * @return array{title: array<string, string>, body: array<string, string>, video_url: string|null, minutes: int, quiz: list<array{q: array<string, string>, options: list<array<string, string>>, answer: int}>|null}
     */
    public static function lesson(array $input): array
    {
        $video = trim(is_string($input['video_url'] ?? null) ? $input['video_url'] : '');
        $embed = null;
        if ($video !== '') {
            $embed = str_starts_with($video, 'https://www.youtube-nocookie.com/embed/') || str_starts_with($video, 'https://player.vimeo.com/video/')
                ? $video : SiteContent::videoEmbed($video);
            if ($embed === null) {
                throw new InvalidArgumentException('Use a YouTube or Vimeo link for the video.');
            }
        }

        $quiz = [];
        foreach (is_array($input['quiz'] ?? null) ? array_slice($input['quiz'], 0, 10) : [] as $i => $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $n = $i + 1;
            $options = [];
            foreach (is_array($raw['options'] ?? null) ? array_slice($raw['options'], 0, 5) : [] as $option) {
                $text = self::texts($option, 200, false);
                if ($text['en'] !== '') {
                    $options[] = $text;
                }
            }
            $answer = is_numeric($raw['answer'] ?? null) ? (int) $raw['answer'] : -1;
            if (count($options) < 2 || $answer < 0 || $answer >= count($options)) {
                throw new InvalidArgumentException("Question {$n} needs at least two answers and one marked correct.");
            }
            $quiz[] = ['q' => self::texts($raw['q'] ?? null, 300, true, "question {$n}"), 'options' => $options, 'answer' => $answer];
        }

        return [
            'title' => self::texts($input['title'] ?? null, 120, true, 'title'),
            'body' => self::texts($input['body'] ?? null, 8000, false),
            'video_url' => $embed,
            'minutes' => max(1, min(60, is_numeric($input['minutes'] ?? null) ? (int) $input['minutes'] : 5)),
            'quiz' => $quiz === [] ? null : $quiz,
        ];
    }

    /**
     * Every text a member will read in a course, labelled for the claim checker.
     *
     * @return array<string, string>
     */
    public static function readable(Course $course): array
    {
        $out = [];
        foreach (self::LANGUAGES as $lang) {
            $out["course.title.{$lang}"] = $course->title[$lang] ?? '';
            $out["course.summary.{$lang}"] = $course->summary[$lang] ?? '';
            foreach ($course->lessons as $l) {
                $out["lesson {$l->position}.title.{$lang}"] = $l->title[$lang] ?? '';
                $out["lesson {$l->position}.body.{$lang}"] = $l->body[$lang] ?? '';
                foreach ($l->quiz ?? [] as $qi => $q) {
                    $out["lesson {$l->position}.quiz ".($qi + 1).".{$lang}"] = ($q['q'][$lang] ?? '').' '.implode(' ', array_map(fn (array $o): string => $o[$lang] ?? '', $q['options']));
                }
            }
        }

        return array_filter($out, fn (string $t): bool => trim($t) !== '');
    }
}
