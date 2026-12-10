<?php

declare(strict_types=1);

namespace App\Domain\Academy;

use App\Domain\Sites\ClaimChecker;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Staff writing courses. Every change is audited. Wording is run through the same claim checker as
 * member websites; publishing a course with flagged wording needs a reason that says it was checked.
 */
final class AcademyEditor
{
    public function __construct(private readonly AuditLogger $audit, private readonly ClaimChecker $checker) {}

    /** @param  array<mixed>  $input */
    public function create(array $input, User $actor): Course
    {
        $title = LessonContent::texts($input['title'] ?? null, 120, true, 'title');
        $slug = Str::slug($title['en']) ?: 'course';
        $base = $slug;
        for ($i = 2; Course::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        $course = Course::create(['slug' => mb_substr($slug, 0, 60), 'title' => $title, 'summary' => LessonContent::texts($input['summary'] ?? null, 400, false),
            'path' => $this->path($input['path'] ?? null), 'position' => (int) Course::query()->max('position') + 1, 'status' => Course::DRAFT, 'required' => false]);
        $this->audit->record('academy.course_created', $course, 'New course', ['slug' => $course->slug], $actor);

        return $course;
    }

    /** @param  array<mixed>  $input */
    public function update(Course $course, array $input, User $actor): void
    {
        $course->fill(['title' => LessonContent::texts($input['title'] ?? null, 120, true, 'title'), 'summary' => LessonContent::texts($input['summary'] ?? null, 400, false),
            'path' => $this->path($input['path'] ?? null), 'required' => (bool) ($input['required'] ?? false)])->save();
        $this->check($course);
        $this->audit->record('academy.course_updated', $course, 'Course details changed', [], $actor);
    }

    /** @param  array<mixed>  $input */
    public function saveLesson(Course $course, ?Lesson $lesson, array $input, User $actor): Lesson
    {
        $data = LessonContent::lesson($input);
        if ($lesson === null) {
            $lesson = $course->lessons()->create($data + ['position' => (int) $course->lessons()->max('position') + 1]);
            $this->audit->record('academy.lesson_added', $course, 'Lesson added', ['lesson_id' => $lesson->id], $actor);
        } else {
            $lesson->fill($data)->save();
            $this->audit->record('academy.lesson_updated', $course, 'Lesson changed', ['lesson_id' => $lesson->id, 'published' => $course->isPublished()], $actor);
        }
        $this->check($course->fresh() ?? $course);

        return $lesson;
    }

    public function deleteLesson(Lesson $lesson, User $actor): void
    {
        $course = $lesson->course;
        if ($course->isPublished() && $course->lessons()->count() <= 1) {
            throw new InvalidArgumentException('A published course needs at least one lesson. Unpublish it first.');
        }
        $this->audit->record('academy.lesson_deleted', $course, 'Lesson deleted', ['lesson_id' => $lesson->id, 'title' => $lesson->title['en'] ?? ''], $actor);
        $lesson->delete();
        $this->check($course->fresh() ?? $course);
    }

    public function move(Lesson $lesson, int $by): void
    {
        DB::transaction(function () use ($lesson, $by): void {
            $ids = $lesson->course->lessons()->pluck('id')->all();
            $i = array_search($lesson->id, $ids, true);
            if (! is_int($i)) {
                return;
            }
            $j = $i + $by;
            if ($j < 0 || $j >= count($ids)) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $position => $id) {
                Lesson::query()->whereKey($id)->update(['position' => $position + 1]);
            }
        });
    }

    public function publish(Course $course, string $reason, User $actor): void
    {
        if ($course->lessons()->count() === 0) {
            throw new InvalidArgumentException('Add at least one lesson before publishing.');
        }
        $flags = $this->check($course);
        if ($flags !== [] && ! str_contains(mb_strtolower($reason), 'checked')) {
            throw new InvalidArgumentException('Some wording was flagged. Review it, then publish with a reason that says it was checked (for example "Checked: quoting the rule, not a claim").');
        }
        $course->forceFill(['status' => Course::PUBLISHED, 'published_at' => $course->published_at ?? now()])->save();
        $this->audit->record('academy.course_published', $course, $reason, ['flags' => count($flags)], $actor);
    }

    public function unpublish(Course $course, string $reason, User $actor): void
    {
        $course->forceFill(['status' => Course::DRAFT])->save();
        $this->audit->record('academy.course_unpublished', $course, $reason, [], $actor);
    }

    /** @return list<array{field: string, category: string, phrase: string}> */
    public function check(Course $course): array
    {
        $course->load('lessons');
        $flags = $this->checker->check(LessonContent::readable($course));
        $course->forceFill(['flags' => $flags])->save();

        return $flags;
    }

    private function path(mixed $value): string
    {
        return is_string($value) && isset(Course::PATHS[$value]) ? $value : 'general';
    }
}
