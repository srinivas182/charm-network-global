<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Academy\Academy;
use App\Domain\Academy\AcademySettings;
use App\Domain\Academy\Course;
use App\Domain\Academy\Lesson;
use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use App\Domain\Team\TeamNotes;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** D18 · Academy: learning paths, lessons and quizzes, certificates, and the team's progress. */
final class AcademyController
{
    use CurrentMember;

    public function __construct(private readonly Academy $academy) {}

    public function index(Request $request, GenealogyRepository $genealogy): Response
    {
        $member = $this->member($request);
        $locale = app()->getLocale();
        $done = $this->academy->done($member);
        $completions = DB::table('course_completions')->where('member_id', $member->id)->pluck('completed_at', 'course_id');
        $tab = $request->query('tab') === 'team' ? 'team' : 'learn';

        $courses = $this->academy->published()->map(fn (Course $c): array => [
            'slug' => $c->slug, 'path' => $c->path, 'title' => Course::pick($c->title, $locale), 'summary' => Course::pick($c->summary, $locale),
            'lessons' => (int) $c->getAttribute('lessons_count'), 'done' => $done[$c->id] ?? 0, 'required' => $c->required,
            'completedAt' => isset($completions[$c->id]) ? CarbonImmutable::parse((string) $completions[$c->id], 'UTC')->toIso8601String() : null,
        ])->all();

        return Inertia::render('academy', [
            'tab' => $tab,
            'paths' => array_map(fn (string $label): string => __($label), Course::PATHS),
            'courses' => $courses,
            'team' => $tab === 'team' ? $this->academy->team($member, $genealogy) : [],
            'websiteGate' => $this->academy->websiteGate($member)?->slug,
        ]);
    }

    public function course(Request $request, string $slug): Response
    {
        $member = $this->member($request);
        $course = $this->published($slug);
        $locale = app()->getLocale();
        $progress = DB::table('lesson_progress')->where('member_id', $member->id)->whereIn('lesson_id', $course->lessons->pluck('id'))->get()->keyBy('lesson_id');
        $completion = DB::table('course_completions')->where('member_id', $member->id)->where('course_id', $course->id)->first();

        return Inertia::render('academy-course', [
            'course' => ['slug' => $course->slug, 'title' => Course::pick($course->title, $locale), 'summary' => Course::pick($course->summary, $locale),
                'path' => __(Course::PATHS[$course->path] ?? $course->path), 'required' => $course->required,
                'translated' => $locale === 'en' || ($course->title[$locale] ?? '') !== ''],
            'lessons' => $course->lessons->map(fn (Lesson $l): array => ['id' => $l->id, 'title' => Course::pick($l->title, $locale), 'minutes' => $l->minutes,
                'quiz' => $l->hasQuiz(), 'video' => $l->video_url !== null, 'done' => ($progress[$l->id]->completed_at ?? null) !== null,
                'score' => isset($progress[$l->id]) && $progress[$l->id]->score !== null ? (int) $progress[$l->id]->score : null])->all(),
            'certificate' => $completion === null ? null : ['code' => (string) $completion->certificate,
                'at' => CarbonImmutable::parse((string) $completion->completed_at, 'UTC')->toIso8601String()],
        ]);
    }

    public function lesson(Request $request, string $slug, Lesson $lesson, AcademySettings $settings): Response
    {
        $member = $this->member($request);
        $course = $this->published($slug);
        abort_unless($lesson->course_id === $course->id, 404);
        $locale = app()->getLocale();
        $ids = $course->lessons->pluck('id')->all();
        $i = (int) array_search($lesson->id, $ids, true);
        $progress = DB::table('lesson_progress')->where('member_id', $member->id)->where('lesson_id', $lesson->id)->first();

        return Inertia::render('academy-lesson', [
            'course' => ['slug' => $course->slug, 'title' => Course::pick($course->title, $locale), 'count' => count($ids)],
            'lesson' => ['id' => $lesson->id, 'number' => $i + 1, 'title' => Course::pick($lesson->title, $locale), 'body' => Course::pick($lesson->body, $locale),
                'video' => $lesson->video_url, 'minutes' => $lesson->minutes,
                'translated' => $locale === 'en' || ($lesson->body[$locale] ?? '') !== '' || ($lesson->body['en'] ?? '') === '',
                // The correct answers never leave the server.
                // Answers are shown in a different order for each member, but always the same order for that member.
                'quiz' => array_map(fn (array $q, int $qi): array => ['q' => Course::pick($q['q'], $locale),
                    'options' => self::shuffled(array_map(fn (array $o, int $oi): array => ['i' => $oi, 'text' => Course::pick($o, $locale)], $q['options'], array_keys($q['options'])), "{$member->id}-{$lesson->id}-{$qi}")],
                    $lesson->quiz ?? [], array_keys($lesson->quiz ?? [])),
                'done' => ($progress->completed_at ?? null) !== null, 'score' => $progress?->score === null ? null : (int) $progress->score],
            'previous' => $i > 0 ? $ids[$i - 1] : null,
            'next' => $i < count($ids) - 1 ? $ids[$i + 1] : null,
            'passMark' => $settings->get()['pass_mark'],
        ]);
    }

    public function complete(Request $request, string $slug, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->course->slug === $slug, 404);
        try {
            $finished = $this->academy->complete($this->member($request), $lesson);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['lesson' => __($e->getMessage())]);
        }

        return $this->afterLesson($lesson, $finished);
    }

    public function answer(Request $request, string $slug, Lesson $lesson): JsonResponse
    {
        abort_unless($lesson->course->slug === $slug, 404);
        $data = $request->validate(['answers' => ['required', 'array'], 'answers.*' => ['integer', 'min:0', 'max:9']]);
        // A passed lesson stays passed: no retake once it counts towards the certificate (test observation).
        $done = DB::table('lesson_progress')->where('member_id', $this->member($request)->id)->where('lesson_id', $lesson->id)->whereNotNull('completed_at')->exists();
        if ($done) {
            return response()->json(['message' => __('You already passed this lesson. Your result and certificate stay as they are.')], 422);
        }
        try {
            $result = $this->academy->answer($this->member($request), $lesson, (array) $data['answers']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => __($e->getMessage())], 422);
        }

        return response()->json($result);
    }

    public function certificate(Request $request, string $slug): HttpResponse
    {
        $member = $this->member($request);
        $course = $this->published($slug);
        $completion = DB::table('course_completions')->where('member_id', $member->id)->where('course_id', $course->id)->first();
        abort_if($completion === null, 404);

        return Pdf::loadView('pdf.academy-certificate', ['name' => $member->user->name, 'course' => Course::pick($course->title, app()->getLocale()),
            'date' => CarbonImmutable::parse((string) $completion->completed_at, 'UTC')->setTimezone('America/New_York')->format('F j, Y'),
            'code' => (string) $completion->certificate, 'verify' => route('certificate', $completion->certificate)])
            ->setPaper('letter', 'landscape')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->download("cng-certificate-{$course->slug}.pdf");
    }

    /** A leader nudges a personal enrollee who has not finished their first courses. */
    public function nudge(Request $request, Member $member, TeamNotes $notes): RedirectResponse
    {
        $leader = $this->member($request);
        abort_unless($member->sponsor_id === $leader->id, 403);
        try {
            $notes->send($leader, $member->loadMissing('user'), 'academy');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['nudge' => $e->getMessage()]);
        }

        return back()->with('status', __('Note sent to :name.', ['name' => $member->user->name]));
    }

    private function afterLesson(Lesson $lesson, bool $finished): RedirectResponse
    {
        $next = $lesson->course->lessons()->where('position', '>', $lesson->position)->first();

        return $finished || $next === null
            ? redirect()->route('member.academy.course', $lesson->course->slug)->with('status', $finished ? __('Course complete! Your certificate is ready.') : __('Lesson complete.'))
            : redirect()->route('member.academy.lesson', [$lesson->course->slug, $next->id])->with('status', __('Lesson complete.'));
    }

    /**
     * @param  list<array{i: int, text: string}>  $options
     * @return list<array{i: int, text: string}>
     */
    private static function shuffled(array $options, string $seed): array
    {
        usort($options, fn (array $a, array $b): int => strcmp(hash('sha256', $seed.'|'.$a['i']), hash('sha256', $seed.'|'.$b['i'])));

        return $options;
    }

    private function published(string $slug): Course
    {
        $course = Course::query()->with('lessons')->where('slug', $slug)->where('status', Course::PUBLISHED)->first();
        abort_if($course === null, 404);

        return $course;
    }
}
