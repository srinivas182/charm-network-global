<?php

declare(strict_types=1);

namespace App\Domain\Academy;

use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use App\Jobs\EvaluateBadges;
use App\Notifications\CourseCompleted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** What members do in the Academy: see their paths, take lessons and quizzes, earn certificates. */
final class Academy
{
    public function __construct(private readonly AcademySettings $settings) {}

    /** @return Collection<int, Course> */
    public function published(): Collection
    {
        return Course::query()->where('status', Course::PUBLISHED)->withCount('lessons')->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Completed lesson ids per course for one member.
     *
     * @return array<int, int> course id => completed lessons
     */
    public function done(Member $member): array
    {
        return DB::table('lesson_progress')->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')
            ->where('member_id', $member->id)->whereNotNull('completed_at')->groupBy('course_id')
            ->pluck(DB::raw('COUNT(*)'), 'course_id')->map(fn ($n): int => (int) $n)->all();
    }

    public function completedCourse(Member $member, Course $course): bool
    {
        return DB::table('course_completions')->where('member_id', $member->id)->where('course_id', $course->id)->exists();
    }

    /** True when every published course in the path is complete (a path with no courses counts as not done). */
    public function completedPath(Member $member, string $path): bool
    {
        $ids = Course::query()->where('status', Course::PUBLISHED)->where('path', $path)->pluck('id');

        return $ids->isNotEmpty() && DB::table('course_completions')->where('member_id', $member->id)->whereIn('course_id', $ids)->count() === $ids->count();
    }

    /** Whether the member may publish a website, and if not, which course to take. */
    public function websiteGate(Member $member): ?Course
    {
        if (! $this->settings->get()['require_compliance_for_website']) {
            return null;
        }

        return Course::query()->where('status', Course::PUBLISHED)->where('required', true)->orderBy('position')->get()
            ->first(fn (Course $c): bool => ! $this->completedCourse($member, $c));
    }

    /** Marks a lesson without a quiz as done. */
    public function complete(Member $member, Lesson $lesson): bool
    {
        $this->assertOpen($lesson);
        if ($lesson->hasQuiz()) {
            throw new InvalidArgumentException('Answer the questions to finish this lesson.');
        }
        $this->record($member, $lesson, null);

        return $this->finishCourseIfDone($member, $lesson->course);
    }

    /**
     * Marks a quiz. Returns the score, whether it passed, and which answers were wrong (no correct answers are revealed).
     *
     * @param  array<int|string, mixed>  $answers  question index => chosen option index
     * @return array{score: int, passed: bool, wrong: list<int>, courseDone: bool}
     */
    public function answer(Member $member, Lesson $lesson, array $answers): array
    {
        $this->assertOpen($lesson);
        $quiz = $lesson->quiz ?? throw new InvalidArgumentException('This lesson has no questions.');
        $wrong = [];
        foreach ($quiz as $i => $q) {
            if (! isset($answers[$i]) || (int) $answers[$i] !== $q['answer']) {
                $wrong[] = $i;
            }
        }
        $score = intdiv((count($quiz) - count($wrong)) * 100, count($quiz));
        $passed = $score >= $this->settings->get()['pass_mark'];

        DB::table('lesson_progress')->upsert([[
            'member_id' => $member->id, 'lesson_id' => $lesson->id, 'score' => $score, 'attempts' => 1,
            'completed_at' => $passed ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]], ['member_id', 'lesson_id'], [
            'score' => $score, 'attempts' => DB::raw('lesson_progress.attempts + 1'), 'updated_at' => now(),
            // Once passed, a lesson stays passed.
            'completed_at' => $passed ? DB::raw('COALESCE(lesson_progress.completed_at, CURRENT_TIMESTAMP)') : DB::raw('lesson_progress.completed_at'),
        ]);

        return ['score' => $score, 'passed' => $passed, 'wrong' => $wrong, 'courseDone' => $passed && $this->finishCourseIfDone($member, $lesson->course)];
    }

    /**
     * Learning progress of the member's personal enrollees, for leaders. Completion only; never quiz answers.
     *
     * @return list<array{id: int, name: string, joinedAt: string, done: int, total: int, paths: array<string, bool>}>
     */
    public function team(Member $leader, GenealogyRepository $genealogy): array
    {
        $courses = $this->published();
        $total = (int) $courses->sum('lessons_count');
        $directs = Member::query()->with('user:id,name')->where('sponsor_id', $leader->id)->whereIn('status', [Member::STATUS_ACTIVE, Member::STATUS_PENDING, Member::STATUS_DORMANT])
            ->latest('joined_at')->limit(200)->get();
        $done = DB::table('lesson_progress')->whereIn('member_id', $directs->pluck('id'))->whereNotNull('completed_at')
            ->whereIn('lesson_id', Lesson::query()->whereIn('course_id', $courses->pluck('id'))->select('id'))
            ->groupBy('member_id')->pluck(DB::raw('COUNT(*)'), 'member_id');

        return array_values($directs->map(fn (Member $m): array => ['id' => $m->id, 'name' => $m->user->name, 'joinedAt' => $m->joined_at->toIso8601String(),
            'done' => (int) ($done[$m->id] ?? 0), 'total' => $total,
            'paths' => collect(array_keys(Course::PATHS))->mapWithKeys(fn (string $p): array => [$p => $this->completedPath($m, $p)])->all()])->all());
    }

    private function record(Member $member, Lesson $lesson, ?int $score): void
    {
        DB::table('lesson_progress')->upsert([[
            'member_id' => $member->id, 'lesson_id' => $lesson->id, 'score' => $score, 'attempts' => 0,
            'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]], ['member_id', 'lesson_id'], ['completed_at' => DB::raw('COALESCE(lesson_progress.completed_at, CURRENT_TIMESTAMP)'), 'updated_at' => now()]);
    }

    private function finishCourseIfDone(Member $member, Course $course): bool
    {
        $lessonIds = $course->lessons()->pluck('id');
        $done = DB::table('lesson_progress')->where('member_id', $member->id)->whereIn('lesson_id', $lessonIds)->whereNotNull('completed_at')->count();
        if ($lessonIds->isEmpty() || $done < $lessonIds->count() || $this->completedCourse($member, $course)) {
            return false;
        }

        DB::table('course_completions')->insertOrIgnore(['member_id' => $member->id, 'course_id' => $course->id,
            'certificate' => strtoupper(Str::random(10)), 'completed_at' => now()]);
        EvaluateBadges::dispatch($member->id)->afterCommit();
        $member->loadMissing('user');
        $member->user->notify(new CourseCompleted(Course::pick($course->title, $member->user->locale ?? 'en'), $course->slug));

        return true;
    }

    private function assertOpen(Lesson $lesson): void
    {
        $lesson->loadMissing('course');
        if (! $lesson->course->isPublished()) {
            throw new InvalidArgumentException('This course is not available.');
        }
    }
}
