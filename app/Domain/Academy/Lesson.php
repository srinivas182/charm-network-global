<?php

declare(strict_types=1);

namespace App\Domain\Academy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One lesson: text, an optional video and an optional short quiz.
 *
 * @property int $id
 * @property int $course_id
 * @property int $position
 * @property array<string, string> $title
 * @property array<string, string> $body
 * @property string|null $video_url
 * @property int $minutes
 * @property list<array{q: array<string, string>, options: list<array<string, string>>, answer: int}>|null $quiz
 * @property-read Course $course
 */
final class Lesson extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['title' => 'array', 'body' => 'array', 'quiz' => 'array'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function hasQuiz(): bool
    {
        return ! empty($this->quiz);
    }
}
