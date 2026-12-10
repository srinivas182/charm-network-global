<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Help\HelpArticle;
use App\Domain\Help\HelpAssistant;
use App\Domain\Help\HelpConversation;
use App\Domain\Help\HelpMessage;
use App\Domain\Help\HelpSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** D23 · Help center and the help assistant (also opened from the Help button on every page). */
final class HelpController
{
    use CurrentMember;

    public function __construct(private readonly HelpAssistant $assistant) {}

    public function index(Request $request): Response
    {
        $locale = app()->getLocale();
        $articles = HelpArticle::query()->where('published', true)->orderBy('sort')->get();

        return Inertia::render('help', [
            'topics' => collect(HelpArticle::TOPICS)->map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => $label,
                'articles' => $articles->where('topic', $key)->map(fn (HelpArticle $a): array => ['slug' => $a->slug, 'title' => $a->titleIn($locale)])->values()->all(),
            ])->filter(fn (array $t): bool => $t['articles'] !== [])->values()->all(),
            'open' => is_string($request->query('article')) ? $request->query('article') : null,
        ]);
    }

    public function article(string $slug): JsonResponse
    {
        $article = HelpArticle::query()->where('slug', $slug)->where('published', true)->firstOrFail();
        $article->increment('views');
        $locale = app()->getLocale();

        return response()->json([
            'slug' => $article->slug,
            'title' => $article->titleIn($locale),
            'body' => $article->bodyIn($locale),
            'link' => $article->screen === null ? null : ['url' => route($article->screen), 'label' => __(HelpArticle::SCREENS[$article->screen] ?? '')],
        ]);
    }

    public function search(Request $request, HelpSearch $search): JsonResponse
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 200);
        $locale = app()->getLocale();

        return response()->json(['results' => array_map(fn (array $r): array => [
            'slug' => $r['article']->slug, 'title' => $r['article']->titleIn($locale),
        ], $q === '' ? [] : $search->find($q, $locale, 6))]);
    }

    public function conversation(Request $request): JsonResponse
    {
        return response()->json($this->present($this->assistant->current($this->member($request))));
    }

    public function ask(Request $request): JsonResponse
    {
        $member = $this->member($request);
        $data = $request->validate(['question' => ['required', 'string', 'max:500']]);

        $key = 'help-ask:'.$member->id;
        if (RateLimiter::tooManyAttempts($key, 30)) {
            throw ValidationException::withMessages(['question' => __('You have asked a lot of questions in a short time. Please wait a few minutes, or talk to a person.')]);
        }
        RateLimiter::hit($key, 3600);

        try {
            $message = $this->assistant->ask($member, (string) $data['question'], app()->getLocale());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['question' => __($e->getMessage())]);
        }

        return response()->json($this->present($message->conversation()->first()));
    }

    public function feedback(Request $request, HelpMessage $message): JsonResponse
    {
        $data = $request->validate(['helpful' => ['required', 'boolean']]);
        $message->loadMissing('conversation');
        abort_unless($message->conversation->member_id === $this->member($request)->id, 404);
        $this->assistant->feedback($message, (bool) $data['helpful']);

        return response()->json(['ok' => true]);
    }

    public function handOff(Request $request): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        try {
            $ticket = $this->assistant->handOff($this->member($request), (string) ($data['note'] ?? ''));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['note' => __($e->getMessage())]);
        }

        return response()->json(['ticket' => $ticket->reference(), 'message' => __('Sent to our support team as ticket :ref. We reply by email.', ['ref' => $ticket->reference()])]);
    }

    /** @return array{id: int|null, messages: list<array<string, mixed>>} */
    private function present(?HelpConversation $conversation): array
    {
        if ($conversation === null) {
            return ['id' => null, 'messages' => []];
        }

        $messages = [];
        foreach ($conversation->messages()->with('article:id,slug')->orderBy('id')->get() as $m) {
            $messages[] = [
                'id' => $m->id,
                'role' => $m->role,
                'body' => $m->body,
                'source' => $m->source,
                'pending' => $m->status === HelpMessage::PENDING,
                'helpful' => $m->helpful,
                'article' => $m->article?->slug,
                'link' => $m->link === null ? null : ['url' => route($m->link['route']), 'label' => __(HelpArticle::SCREENS[$m->link['route']] ?? $m->link['label'])],
            ];
        }

        return ['id' => $conversation->id, 'messages' => $messages];
    }
}
