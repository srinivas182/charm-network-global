<?php

use App\Domain\Academy\AcademySettings;
use App\Domain\Academy\AcademyStarter;
use App\Domain\Academy\Course;
use App\Domain\Academy\Lesson;
use App\Domain\Growth\OnboardingChecklist;
use App\Domain\Members\Member;
use App\Domain\Sites\MemberSite;
use App\Notifications\CourseCompleted;
use App\Notifications\TeamNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    app(AcademyStarter::class)->install();
    Notification::fake();
});

function course(string $slug): Course
{
    return Course::query()->with('lessons')->where('slug', $slug)->sole();
}

/** Correct answers for a lesson's quiz, as a member would pick them. */
function rightAnswers(Lesson $lesson): array
{
    return array_map(fn (array $q) => $q['answer'], $lesson->quiz ?? []);
}

/** Finishes a whole course the way a member does, through the screens. */
function finishCourse(Member $m, Course $course): void
{
    foreach ($course->lessons as $lesson) {
        if ($lesson->hasQuiz()) {
            test()->actingAs($m->user)->postJson("/academy/{$course->slug}/lessons/{$lesson->id}/answer", ['answers' => rightAnswers($lesson)])->assertOk()->assertJsonPath('passed', true);
        } else {
            test()->actingAs($m->user)->post("/academy/{$course->slug}/lessons/{$lesson->id}/complete")->assertRedirect();
        }
    }
}

it('installs starter courses once, in English and Spanish, with flagged examples recorded', function () {
    app(AcademyStarter::class)->install();
    expect(Course::query()->count())->toBe(3)
        ->and(course('first-7-days')->lessons)->toHaveCount(4)
        ->and(course('sharing-honestly')->required)->toBeTrue()
        ->and(course('sharing-honestly')->lessons->every(fn (Lesson $l) => ($l->title['es'] ?? '') !== '' && ($l->body['es'] ?? '') !== ''))->toBeTrue()
        ->and(course('sharing-honestly')->flags)->not->toBeEmpty(); // examples of what not to say are flagged for staff to confirm
});

it('lets a member take a course, never sees the right answers, and earns a certificate', function () {
    $m = activeMember(null, true, 'fake-ok', ['name' => 'Rosa Diaz']);
    $c = course('first-7-days');
    $quizLesson = $c->lessons->first(fn (Lesson $l) => $l->hasQuiz());

    $this->actingAs($m->user)->get('/academy')->assertOk()->assertInertia(fn ($p) => $p->component('academy')->has('courses', 3));
    $this->actingAs($m->user)->get("/academy/{$c->slug}/lessons/{$quizLesson->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->component('academy-lesson')->missing('lesson.quiz.0.answer')->has('lesson.quiz.0.options')->has('lesson.quiz.0.options.0.i'));

    // A quiz lesson can't be skipped with "mark as done", and a low score doesn't pass.
    $this->actingAs($m->user)->post("/academy/{$c->slug}/lessons/{$quizLesson->id}/complete")->assertSessionHasErrors('lesson');
    $wrong = array_map(fn ($a) => $a === 0 ? 1 : 0, rightAnswers($quizLesson));
    $this->actingAs($m->user)->postJson("/academy/{$c->slug}/lessons/{$quizLesson->id}/answer", ['answers' => $wrong])
        ->assertOk()->assertJsonPath('passed', false)->assertJsonPath('score', 0)->assertJsonCount(count($wrong), 'wrong');

    finishCourse($m, $c);

    $completion = DB::table('course_completions')->where('member_id', $m->id)->sole();
    expect(DB::table('lesson_progress')->where('member_id', $m->id)->where('lesson_id', $quizLesson->id)->value('attempts'))->toBe(2);
    Notification::assertSentTo($m->user, CourseCompleted::class);
    $this->actingAs($m->user)->get("/academy/{$c->slug}")->assertInertia(fn ($p) => $p->where('certificate.code', $completion->certificate));
    $this->actingAs($m->user)->get("/academy/{$c->slug}/certificate")->assertOk()->assertHeader('content-type', 'application/pdf');

    auth()->logout();
    $this->get("/certificates/{$completion->certificate}")->assertOk()->assertInertia(fn ($p) => $p->where('certificate.name', 'Rosa Diaz')->where('certificate.course', 'Your first 7 days'));
    $this->get('/certificates/AAAAAAAAAA')->assertOk()->assertInertia(fn ($p) => $p->where('certificate', null));
});

it('shows Spanish members the Spanish lesson, and says when a translation is missing', function () {
    $m = activeMember();
    $m->user->forceFill(['locale' => 'es'])->save();
    $lesson = course('first-7-days')->lessons->first();

    $this->actingAs($m->user)->get("/academy/first-7-days/lessons/{$lesson->id}")
        ->assertInertia(fn ($p) => $p->where('lesson.title', 'Bienvenido a Charm Network Global')->where('lesson.translated', true));

    $lesson->forceFill(['body' => ['en' => 'English only text', 'es' => ''], 'title' => ['en' => 'English title', 'es' => '']])->save();
    $this->actingAs($m->user)->get("/academy/first-7-days/lessons/{$lesson->id}")
        ->assertInertia(fn ($p) => $p->where('lesson.title', 'English title')->where('lesson.translated', false));
});

it('adds the first course to the dashboard checklist', function () {
    $m = activeMember();
    $step = fn () => collect(app(OnboardingChecklist::class)->for($m->fresh()))->firstWhere('key', 'academy');
    expect($step()['done'])->toBeFalse();

    finishCourse($m, course('first-7-days'));
    expect($step()['done'])->toBeTrue();
});

it('can require "Sharing honestly" before a website is published', function () {
    $m = activeMember();
    $this->actingAs($m->user)->post('/website/start', ['template' => 'modern', 'language' => 'en']);

    app(AcademySettings::class)->save(['pass_mark' => 80, 'require_compliance_for_website' => true], 'CNG decision', owner());
    $this->actingAs($m->user)->post('/website/publish')->assertSessionHasErrors('publish');
    expect(MemberSite::query()->sole()->status)->toBe(MemberSite::DRAFT);

    finishCourse($m, course('sharing-honestly'));
    $this->actingAs($m->user)->post('/website/publish')->assertSessionHasNoErrors();
    expect(MemberSite::query()->sole()->status)->toBe(MemberSite::PUBLISHED) // Sprint 24a: published straight away
        ->and(DB::table('audit_logs')->where('action', 'academy.settings_changed')->value('reason'))->toBe('CNG decision');
});

it('shows leaders their personal enrollees\' progress and lets them nudge', function () {
    [$leader, $new] = sponsorLine(2);
    $other = activeMember(); // not in the leader's team

    $this->actingAs($leader->user)->get('/academy?tab=team')
        ->assertInertia(fn ($p) => $p->has('team', 1)->where('team.0.id', $new->id)->where('team.0.done', 0)->missing('team.0.score'));

    $this->actingAs($leader->user)->post("/academy/team/{$new->id}/nudge")->assertRedirect()->assertSessionHasNoErrors();
    Notification::assertSentTo($new->user, TeamNote::class);
    $this->actingAs($leader->user)->post("/academy/team/{$other->id}/nudge")->assertForbidden();
});

it('lets compliance staff write, check and publish a course, with flagged wording needing a checked reason', function () {
    $staff = staff('compliance');
    $this->actingAs(staff('support'))->get('/admin/academy')->assertForbidden();

    $this->actingAs($staff)->post('/admin/academy', ['title' => ['en' => 'Talking about clothing', 'es' => ''], 'path' => 'general'])->assertRedirect();
    $c = Course::query()->where('slug', 'talking-about-clothing')->sole();
    expect($c->status)->toBe(Course::DRAFT);

    $this->actingAs($staff)->post("/admin/academy/{$c->id}/publish", ['action' => 'publish', 'reason' => 'Ready to go'])->assertSessionHasErrors('reason'); // no lessons yet

    $this->actingAs($staff)->post("/admin/academy/{$c->id}/lessons", [
        'title' => ['en' => 'Sizing', 'es' => 'Tallas'], 'body' => ['en' => 'This shirt will make you rich and cure stress.', 'es' => ''],
        'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'minutes' => 3,
        'quiz' => [['q' => ['en' => 'Where is clothing sold?', 'es' => ''], 'options' => [['en' => 'billyisaac.shop', 'es' => ''], ['en' => 'Here', 'es' => '']], 'answer' => 0]],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $lesson = $c->lessons()->sole();
    expect($lesson->video_url)->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')->and($c->fresh()->flags)->not->toBeEmpty();

    $this->actingAs($staff)->post("/admin/academy/{$c->id}/publish", ['action' => 'publish', 'reason' => 'Ready to go'])->assertSessionHasErrors('reason');
    $this->actingAs($staff)->put("/admin/academy/{$c->id}/lessons/{$lesson->id}", ['title' => ['en' => 'Sizing'], 'body' => ['en' => 'Check the size chart before you order.'], 'minutes' => 3,
        'quiz' => $lesson->quiz])->assertSessionHasNoErrors();
    $this->actingAs($staff)->post("/admin/academy/{$c->id}/publish", ['action' => 'publish', 'reason' => 'Ready to go'])->assertSessionHasNoErrors();
    expect($c->fresh()->status)->toBe(Course::PUBLISHED)
        ->and(DB::table('audit_logs')->where('action', 'academy.course_published')->value('reason'))->toBe('Ready to go');

    // Bad input is refused.
    $this->actingAs($staff)->post("/admin/academy/{$c->id}/lessons", ['title' => ['en' => 'X'], 'video_url' => 'https://example.com/v'])->assertSessionHasErrors('lesson');
    $this->actingAs($staff)->post("/admin/academy/{$c->id}/lessons", ['title' => ['en' => 'X'], 'quiz' => [['q' => ['en' => 'Q?'], 'options' => [['en' => 'only one']], 'answer' => 0]]])->assertSessionHasErrors('lesson');
    $this->actingAs($staff)->delete("/admin/academy/{$c->id}/lessons/{$lesson->id}")->assertSessionHasErrors('lesson'); // last lesson of a published course

    // Members don't see drafts.
    $m = activeMember();
    $this->actingAs($staff)->post("/admin/academy/{$c->id}/publish", ['action' => 'unpublish', 'reason' => 'Rewriting it']);
    $this->actingAs($m->user)->get('/academy/talking-about-clothing')->assertNotFound();
});

it('reorders lessons', function () {
    $c = course('first-7-days');
    [$a, $b] = [$c->lessons[0], $c->lessons[1]];
    $this->actingAs(owner())->post("/admin/academy/{$c->id}/lessons/{$b->id}/move", ['direction' => 'up'])->assertRedirect();
    expect(course('first-7-days')->lessons->pluck('id')->take(2)->all())->toBe([$b->id, $a->id]);
});

it('uses course wording approved by CNG')->todo();
