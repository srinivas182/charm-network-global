<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Help\AiClient;
use App\Domain\Help\HelpArticle;
use App\Domain\Help\HelpEditor;
use App\Domain\Help\HelpMessage;
use App\Domain\Help\HelpText;
use App\Domain\Help\ImportZendeskHelp;
use App\Domain\Help\ZendeskHelpImport;
use App\Domain\Settings\CompanyDetails;
use App\Domain\Sites\ClaimChecker;
use App\Domain\Support\ZendeskClient;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A23 · Help center: articles, questions the assistant could not answer, and feedback. */
final class HelpController
{
    public function __construct(private readonly HelpEditor $editor) {}

    public function index(Request $request, AiClient $ai): Response
    {
        $since = now()->subDays(30);
        $answers = HelpMessage::query()->where('role', HelpMessage::ASSISTANT)->where('created_at', '>=', $since);

        return Inertia::render('admin/help', [
            'tab' => in_array($request->query('tab'), ['articles', 'questions'], true) ? $request->query('tab') : 'articles',
            'articles' => HelpArticle::query()->orderBy('sort')->get()->map(fn (HelpArticle $a): array => [
                'id' => $a->id, 'slug' => $a->slug, 'topic' => $a->topic, 'title' => $a->title, 'body' => $a->body,
                'keywords' => ['en' => implode(', ', $a->keywords['en'] ?? []), 'es' => implode(', ', $a->keywords['es'] ?? [])],
                'screen' => $a->screen, 'published' => $a->published, 'views' => $a->views, 'helpful' => $a->helpful, 'unhelpful' => $a->unhelpful,
                'source' => $a->source, 'externalUrl' => $a->external_url, 'changedInZendesk' => $a->changed_in_zendesk,
            ])->all(),
            // Sprint 29f · Zendesk Help Center import.
            'zendesk' => ['connected' => app(ZendeskClient::class)->isConfigured(), 'last' => app(ZendeskHelpImport::class)->latest()],
            'topics' => HelpArticle::TOPICS,
            'screens' => HelpArticle::SCREENS,
            'stats' => [
                'asked' => (clone $answers)->count(),
                'fromRecords' => (clone $answers)->where('source', 'fact')->count(),
                'fromArticles' => (clone $answers)->where('source', 'article')->count(),
                'ai' => (clone $answers)->where('source', 'ai')->count(),
                'refused' => (clone $answers)->where('source', 'refusal')->count(),
                'unanswered' => (clone $answers)->where('source', 'fallback')->count(),
                'helpful' => (clone $answers)->where('helpful', true)->count(),
                'unhelpful' => (clone $answers)->where('helpful', false)->count(),
                'aiOn' => $ai->isAvailable(),
            ],
            'company' => app(CompanyDetails::class)->get(),
            // Questions only: never the member's name or account details.
            'unanswered' => $this->unanswered($since),
        ]);
    }

    /** Sprint 25i · Returns address and support contact (audited, with a reason). */
    public function company(Request $request, CompanyDetails $company): RedirectResponse
    {
        $data = $request->validate([
            'returns_address' => ['required', 'string', 'min:10', 'max:400'],
            'support_email' => ['nullable', 'email', 'max:190'],
            'support_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().-]+$/'],
            'billing_descriptor' => ['nullable', 'string', 'max:40'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $company->save([
            'returns_address' => (string) $data['returns_address'],
            'support_email' => isset($data['support_email']) ? (string) $data['support_email'] : null,
            'support_phone' => isset($data['support_phone']) ? (string) $data['support_phone'] : null,
            'billing_descriptor' => isset($data['billing_descriptor']) ? (string) $data['billing_descriptor'] : null,
        ], (string) $data['reason'], $this->user($request));

        return back()->with('status', 'Company contact and returns details saved.');
    }

    /** Sprint 29f · Imports the Zendesk Help Center now (queued); new articles arrive hidden for review. */
    public function importZendesk(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        if (! app(ZendeskClient::class)->isConfigured()) {
            return back()->withErrors(['zendesk' => 'Connect Zendesk first under Integrations.']);
        }

        ImportZendeskHelp::dispatch($user->id);
        $audit->record('help.zendesk_import_requested', 'platform', 'Import from Zendesk', [], $user);

        return back()->with('status', 'Importing from Zendesk. New articles appear here, hidden until you publish them. Refresh in a minute.');
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, HelpArticle $article): RedirectResponse
    {
        return $this->save($request, $article);
    }

    public function publish(Request $request, HelpArticle $article): RedirectResponse
    {
        $data = $request->validate(['published' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->editor->publish($article, (bool) $data['published'], (string) $data['reason'], $this->user($request));

        return back()->with('status', $data['published'] ? 'Article published.' : 'Article hidden from members.');
    }

    private function save(Request $request, ?HelpArticle $article): RedirectResponse
    {
        try {
            $flags = $this->editor->save($article, $request->only(['title', 'body', 'topic', 'screen', 'keywords']), $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['article' => $e->getMessage()]);
        }

        $warning = $flags === [] ? '' : ' Check this wording before publishing: '.implode(', ', array_map(fn (array $f): string => '"'.$f['phrase'].'" ('.(ClaimChecker::LABELS[$f['category']] ?? $f['category']).')', $flags)).'.';

        return back()->with('status', ($article === null ? 'Article created (not published yet).' : 'Article saved.').$warning);
    }

    /**
     * Questions with no answer or marked not helpful, the same question grouped with a count.
     *
     * @return list<array{id: int, question: string, why: string, times: int, at: string|null}>
     */
    private function unanswered(\DateTimeInterface $since): array
    {
        $groups = [];
        $rows = HelpMessage::query()->where('role', HelpMessage::ASSISTANT)->where('created_at', '>=', $since)
            ->where(fn ($q) => $q->where('source', 'fallback')->orWhere('helpful', false))
            ->latest('id')->limit(500)->get(['id', 'question', 'source', 'helpful', 'created_at']);

        foreach ($rows as $m) {
            $key = HelpText::normal((string) $m->question);
            if (! isset($groups[$key])) {
                $groups[$key] = ['id' => $m->id, 'question' => (string) $m->question, 'why' => $m->source === 'fallback' ? 'No answer' : 'Marked not helpful', 'times' => 0, 'at' => $m->created_at?->toIso8601String()];
            }
            $groups[$key]['times']++;
        }
        $list = array_values($groups);
        usort($list, fn (array $a, array $b): int => $b['times'] <=> $a['times']);

        return array_slice($list, 0, 50);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
