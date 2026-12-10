<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Academy\AcademyEditor;
use App\Domain\Academy\AcademySettings;
use App\Domain\Academy\Course;
use App\Domain\Academy\Lesson;
use App\Domain\Sites\ClaimChecker;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A20 · Academy: write, check and publish courses; see how members are doing. */
final class AcademyController
{
    public function __construct(private readonly AcademyEditor $editor) {}

    public function index(AcademySettings $settings): Response
    {
        $members = DB::table('members')->whereNotNull('sponsor_id')->whereIn('status', ['active', 'dormant'])->count();
        $started = DB::table('lesson_progress')->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')
            ->groupBy('course_id')->pluck(DB::raw('COUNT(DISTINCT member_id)'), 'course_id');
        $completed = DB::table('course_completions')->groupBy('course_id')->pluck(DB::raw('COUNT(*)'), 'course_id');
        $scores = DB::table('lesson_progress')->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')->whereNotNull('score')
            ->groupBy('course_id')->pluck(DB::raw('AVG(score)'), 'course_id');

        return Inertia::render('admin/academy', [
            'courses' => Course::query()->withCount('lessons')->orderBy('position')->get()->map(fn (Course $c): array => [
                'id' => $c->id, 'slug' => $c->slug, 'title' => $c->title['en'] ?? '', 'path' => Course::PATHS[$c->path] ?? $c->path, 'status' => $c->status,
                'required' => $c->required, 'lessons' => (int) $c->getAttribute('lessons_count'), 'flags' => count($c->flags ?? []),
                'spanish' => ($c->title['es'] ?? '') !== '', 'started' => (int) ($started[$c->id] ?? 0), 'completed' => (int) ($completed[$c->id] ?? 0),
                'avgScore' => isset($scores[$c->id]) ? (int) round((float) $scores[$c->id]) : null,
            ])->all(),
            'members' => $members,
            'paths' => Course::PATHS,
            'settings' => $settings->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $course = $this->attempt(fn () => $this->editor->create((array) $request->input(), $this->user($request)), 'title');

        return redirect()->route('admin.academy.show', $course)->with('status', 'Course created as a draft. Add lessons, then publish.');
    }

    public function show(Course $course): Response
    {
        $course->load('lessons');
        $stats = DB::table('lesson_progress')->whereIn('lesson_id', $course->lessons->pluck('id'))->groupBy('lesson_id')
            ->get(['lesson_id', DB::raw('COUNT(completed_at) as done'), DB::raw('AVG(score) as score'), DB::raw('AVG(attempts) as attempts')])->keyBy('lesson_id');

        return Inertia::render('admin/academy-course', [
            'course' => ['id' => $course->id, 'slug' => $course->slug, 'title' => $course->title, 'summary' => $course->summary, 'path' => $course->path,
                'status' => $course->status, 'required' => $course->required,
                'flags' => array_map(fn (array $f): array => $f + ['label' => ClaimChecker::LABELS[$f['category']] ?? $f['category']], $course->flags ?? [])],
            'lessons' => $course->lessons->map(fn (Lesson $l): array => ['id' => $l->id, 'title' => $l->title, 'body' => $l->body, 'video_url' => $l->video_url ?? '',
                'minutes' => $l->minutes, 'quiz' => $l->quiz ?? [], 'done' => (int) ($stats[$l->id]->done ?? 0),
                'avgScore' => isset($stats[$l->id]) && $stats[$l->id]->score !== null ? (int) round((float) $stats[$l->id]->score) : null])->all(),
            'paths' => Course::PATHS,
        ]);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        $this->attempt(fn () => $this->editor->update($course, (array) $request->input(), $this->user($request)), 'title');

        return back()->with('status', 'Course saved.');
    }

    public function saveLesson(Request $request, Course $course, ?Lesson $lesson = null): RedirectResponse
    {
        abort_if($lesson !== null && $lesson->course_id !== $course->id, 404);
        $this->attempt(fn () => $this->editor->saveLesson($course, $lesson, (array) $request->input(), $this->user($request)), 'lesson');

        return back()->with('status', $lesson === null ? 'Lesson added.' : 'Lesson saved.');
    }

    public function deleteLesson(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $this->attempt(fn () => $this->editor->deleteLesson($lesson, $this->user($request)), 'lesson');

        return back()->with('status', 'Lesson deleted.');
    }

    public function moveLesson(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $this->editor->move($lesson, $request->input('direction') === 'up' ? -1 : 1);

        return back();
    }

    public function publish(Request $request, Course $course): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:publish,unpublish'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->attempt(fn () => $data['action'] === 'publish'
            ? $this->editor->publish($course, (string) $data['reason'], $this->user($request))
            : $this->editor->unpublish($course, (string) $data['reason'], $this->user($request)), 'reason');

        return back()->with('status', $data['action'] === 'publish' ? 'Published. Members can take this course now.' : 'Unpublished. Members no longer see this course; their progress is kept.');
    }

    public function settings(Request $request, AcademySettings $settings): RedirectResponse
    {
        $data = $request->validate(['pass_mark' => ['required', 'integer', 'min:50', 'max:100'], 'require_compliance_for_website' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $settings->save(['pass_mark' => (int) $data['pass_mark'], 'require_compliance_for_website' => (bool) $data['require_compliance_for_website']], (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Settings saved.');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action, string $field): mixed
    {
        try {
            return $action();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
