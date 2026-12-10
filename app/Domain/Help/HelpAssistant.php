<?php

declare(strict_types=1);

namespace App\Domain\Help;

use App\Domain\Members\Member;
use App\Domain\Sites\ClaimChecker;
use App\Domain\Support\SupportDesk;
use App\Domain\Support\SupportTicket;
use App\Jobs\AnswerHelpWithAi;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * The help assistant (D23). Answers in this order:
 *  1. questions asking what someone could earn: never a figure, a pointer to the Income Disclosure;
 *  2. questions about the member's own account: from their records (MemberFacts);
 *  3. other questions: worded by AI from approved articles when CNG has turned AI on,
 *     otherwise the best matching article, otherwise an honest "no answer" and a person.
 * Every answer worded by AI goes through the claim checker before it is shown.
 */
final class HelpAssistant
{
    /** A conversation continues while the member keeps asking within this many minutes. */
    private const CONTINUE_MINUTES = 120;

    public function __construct(
        private readonly HelpIntents $intents,
        private readonly HelpSearch $search,
        private readonly MemberFacts $facts,
        private readonly AiClient $ai,
        private readonly ClaimChecker $checker,
        private readonly SupportDesk $desk,
    ) {}

    public function current(Member $member): ?HelpConversation
    {
        return HelpConversation::query()->where('member_id', $member->id)->whereNull('support_ticket_id')
            ->where('updated_at', '>=', now()->subMinutes(self::CONTINUE_MINUTES))->latest('id')->first();
    }

    /** Records the question and its answer (or a pending answer, worded by AI in the background). */
    public function ask(Member $member, string $question, string $locale): HelpMessage
    {
        $question = mb_substr(trim((string) preg_replace('/[^\P{C}\n]/u', '', $question)), 0, 500);
        if (mb_strlen($question) < 3) {
            throw new InvalidArgumentException('Type a question.');
        }
        $locale = in_array($locale, ['en', 'es'], true) ? $locale : 'en';

        $conversation = $this->current($member) ?? HelpConversation::query()->create(['member_id' => $member->id, 'locale' => $locale]);
        $conversation->forceFill(['locale' => $locale])->touch();
        $conversation->messages()->create(['role' => HelpMessage::USER, 'body' => $question]);

        $answer = $this->answer($member, $question, $locale);
        $message = $conversation->messages()->create($answer + ['role' => HelpMessage::ASSISTANT, 'question' => $question]);

        if ($message->status === HelpMessage::PENDING) {
            AnswerHelpWithAi::dispatch($message->id)->afterCommit();
        }

        return $message;
    }

    /** @return array{body: string, source: string, intent: string|null, help_article_id: int|null, link: array{route: string, label: string}|null, status: string} */
    public function answer(Member $member, string $question, string $locale): array
    {
        $intent = $this->intents->detect($question);

        if ($intent === HelpIntents::EARNINGS) {
            return $this->reply(__('I can\'t tell you what you could earn. Earnings depend on many things, including your own effort and the purchases of customers and your team. The Income Disclosure Statement shows what members actually earned.', [], $locale), 'refusal', $intent, null, 'income-disclosure', $locale);
        }

        if ($intent !== null) {
            return $this->fromRecords($member, $intent, $locale);
        }

        $matches = $this->search->find($question, $locale);
        if ($this->ai->isAvailable()) {
            return ['body' => '', 'source' => 'ai', 'intent' => null, 'help_article_id' => $matches[0]['article']->id ?? null, 'link' => null, 'status' => HelpMessage::PENDING];
        }

        if ($matches !== [] && $matches[0]['score'] >= HelpSearch::CONFIDENT) {
            return $this->fromArticle($matches[0]['article'], $locale);
        }

        return $this->fallback($locale);
    }

    /** Called by the queued job: words the answer with AI, using only approved content and the member's records. */
    public function completeWithAi(HelpMessage $message): void
    {
        if ($message->status !== HelpMessage::PENDING) {
            return;
        }
        $message->loadMissing('conversation.member');
        $conversation = $message->conversation;
        $locale = $conversation->locale;
        $question = (string) $message->question;
        $matches = $this->search->find($question, $locale, 3);

        $context = [];
        foreach ($matches as $m) {
            $context[] = '## '.$m['article']->titleIn($locale)."\n".$m['article']->bodyIn($locale);
        }
        $context[] = "## The member's own account (today)\n".$this->factLines($this->facts->for($conversation->member), $locale);

        $language = $locale === 'es' ? 'Spanish' : 'English';
        $system = <<<TXT
            You are the help assistant in the Charm Network Global member back office.
            Answer ONLY from the CONTEXT below: CNG's approved help articles and this member's own account details.
            If the CONTEXT does not answer the question, reply with exactly: NO_ANSWER
            Never predict, estimate or promise earnings or income, never describe lifestyle, health or financial results, and never give legal, tax or medical advice.
            Do not invent features, prices, dates or rules. Reply in {$language}, in plain text, in at most 120 words, friendly and direct.
            TXT;

        $reply = $this->ai->reply($system, "CONTEXT:\n".implode("\n\n", $context)."\n\nQUESTION:\n".$question);
        $flagged = $reply !== null && $this->checker->check(['answer' => $reply]) !== [];

        if ($reply === null || $reply === '' || str_contains($reply, 'NO_ANSWER') || $flagged) {
            $fallback = $matches !== [] && $matches[0]['score'] >= HelpSearch::CONFIDENT ? $this->fromArticle($matches[0]['article'], $locale) : $this->fallback($locale);
            $message->forceFill($fallback)->save();

            return;
        }

        $top = $matches[0]['article'] ?? null;
        $message->forceFill([
            'body' => mb_substr($reply, 0, 2000),
            'source' => 'ai',
            'help_article_id' => $top?->id,
            'link' => $top?->screen === null ? null : ['route' => $top->screen, 'label' => HelpArticle::SCREENS[$top->screen] ?? ''],
            'status' => HelpMessage::READY,
        ])->save();
    }

    public function feedback(HelpMessage $message, bool $helpful): void
    {
        if ($message->role !== HelpMessage::ASSISTANT || $message->helpful !== null) {
            return;
        }
        $message->forceFill(['helpful' => $helpful])->save();
        if ($message->help_article_id !== null) {
            HelpArticle::query()->whereKey($message->help_article_id)->increment($helpful ? 'helpful' : 'unhelpful');
        }
    }

    /** Hands the conversation to a person: a support ticket (sent on to Zendesk) with the whole conversation. */
    public function handOff(Member $member, string $note): SupportTicket
    {
        $conversation = $this->current($member) ?? throw new InvalidArgumentException('Ask a question first, or open a ticket in Support.');
        $member->loadMissing('user');
        $lines = [];
        foreach ($conversation->messages()->orderBy('id')->get() as $m) {
            $lines[] = ($m->role === HelpMessage::USER ? 'Member: ' : 'Assistant: ').$m->body;
        }
        $first = (string) $conversation->messages()->where('role', HelpMessage::USER)->orderBy('id')->value('body');

        $ticket = $this->desk->open($member->user, [
            'category' => 'other',
            'subject' => mb_substr('Help assistant: '.$first, 0, 150),
            'body' => mb_substr(trim($note."\n\n— Conversation with the help assistant —\n".implode("\n", $lines)), 0, 5000),
        ]);
        $conversation->forceFill(['support_ticket_id' => $ticket->id])->save();

        return $ticket;
    }

    /** @return array{body: string, source: string, intent: string|null, help_article_id: int|null, link: array{route: string, label: string}|null, status: string} */
    private function fromRecords(Member $member, string $intent, string $locale): array
    {
        $f = $this->facts->for($member);
        $money = fn (int $cents): string => Money::cents($cents)->format();
        $date = fn (?string $d): string => self::day($d, $locale);
        $t = fn (string $key, array $replace = []): string => __($key, $replace, $locale);

        switch ($intent) {
            case 'money':
                $m = $f['money'];
                $parts = [$m['heldCents'] > 0
                    ? $t('You have :held in the 13-day hold.', ['held' => $money($m['heldCents'])]).($m['nextRelease'] === null ? '' : ' '.$t('The next :amount is released on :date.', ['amount' => $money($m['nextRelease']['cents']), 'date' => $date($m['nextRelease']['at'])]))
                    : $t('Nothing is in the 13-day hold right now.')];
                $parts[] = $t(':available is released and in your wallet.', ['available' => $money($m['availableCents'])]);
                $parts[] = $f['blockers'] === []
                    ? $t('Your payout checklist is complete, so released money goes out in the next payout batch.')
                    : $t('Before you can be paid: :list.', ['list' => implode('; ', array_map(fn (string $b): string => rtrim($t(str_starts_with($b, 'Held for review') ? 'Held for review by CNG' : $b), '.'), $f['blockers']))]);
                $parts[] = $t('Each commission is held for 13 days after the purchase, in case of a refund.');

                return $this->reply(implode(' ', $parts), 'fact', $intent, null, 'member.wallet', $locale);

            case 'dormant':
                $text = $f['dormant'] === null
                    ? $t('Your account is active, not dormant.')
                    : $t('Your account is dormant, so you are not earning commissions right now. Buy a Books Package before :date to restart and keep your place in the team.', ['date' => $date($f['dormant']['deadline'])]);

                return $this->reply($text, 'fact', $intent, null, 'member.books', $locale);

            case 'order':
                $o = $f['lastOrder'];
                if ($o === null) {
                    return $this->reply($t('You have no Books orders yet.'), 'fact', $intent, null, 'member.books', $locale);
                }
                $state = match ($o['print']) {
                    'shipped' => $t('It has shipped.').($o['tracking'] !== null ? ' '.$t('The tracking link is in Books & auto-ship.') : ''),
                    'in_production', 'created' => $t('It is being printed. Printing usually takes a few working days before it ships.'),
                    'queued' => $t('It is waiting to go to print.'),
                    'problem' => $t('There is a problem with it. Please talk to a person so we can fix it.'),
                    'cancelled' => $t('It was cancelled.'),
                    default => $o['status'] === 'paid' ? $t('It is paid and on its way to print.') : $t('Its payment status is :status.', ['status' => $o['status']]),
                };

                return $this->reply($t('Your latest Books order is :ref, placed on :date.', ['ref' => $o['reference'], 'date' => $date($o['at'])]).' '.$state, 'fact', $intent, null, 'member.books', $locale);

            case 'autoship':
                $a = $f['autoship'];
                $text = match (true) {
                    $a === null => $t('Auto-ship is off. Buy a one-time Books Package in each cycle to stay active, or turn auto-ship on.'),
                    $a['status'] === 'past_due' => $t('Your last auto-ship payment did not go through. We will try again on :date. You can change the card in Books & auto-ship.', ['date' => $date($a['nextRetryOn'] ?? $a['nextChargeOn'])]),
                    $a['skipped'] => $t('Auto-ship is on, and you skipped this month. The next charge is on :date.', ['date' => $date($a['nextChargeOn'])]),
                    default => $t('Auto-ship is on. The next charge is on :date', ['date' => $date($a['nextChargeOn'])]).($a['card'] !== null ? ' '.$t('to :card.', ['card' => $a['card']]) : '.'),
                };

                return $this->reply($text, 'fact', $intent, null, 'member.books', $locale);

            case 'rank':
                $r = $f['rank'];
                $text = $r === null
                    ? $t('Your clothing rank is set by your own clothing purchases in a cycle. You have no open cycle right now.')
                    : $t('Your clothing rank this cycle is :rank, from :spent of your own clothing purchases.', ['rank' => 'CP'.($r['cp'] ?? 0), 'spent' => $money($r['clothingCents'])])
                        .($r['next'] === null ? '' : ' '.$t(':need more reaches :next.', ['need' => $money($r['next']['needCents']), 'next' => 'CP'.$r['next']['rank']]));

                return $this->reply($text, 'fact', $intent, null, 'dashboard', $locale);

            default: // cycle
                $c = $f['cycle'];
                if ($c === null) {
                    return $this->reply($t('You have no open cycle right now. Your first cycle starts with your first Books Package.'), 'fact', 'cycle', null, 'member.books', $locale);
                }
                $text = $t('You are on day :day of :days in cycle :number. It resets on :date.', ['day' => $c['day'], 'days' => $c['days'], 'number' => $c['number'], 'date' => $date($c['resetsOn'])]).' '
                    .($c['hasBooks'] ? $t('You have a Books purchase in this cycle, so you are active for it.') : $t('You have no Books purchase in this cycle yet. Buy one before :date to stay active.', ['date' => $date($c['resetsOn'])]));

                return $this->reply($text, 'fact', 'cycle', null, $c['hasBooks'] ? 'dashboard' : 'member.books', $locale);
        }
    }

    /** @return array{body: string, source: string, intent: string|null, help_article_id: int|null, link: array{route: string, label: string}|null, status: string} */
    private function fromArticle(HelpArticle $article, string $locale): array
    {
        $paragraphs = preg_split('/\n\s*\n/', $article->bodyIn($locale)) ?: [];

        return $this->reply((string) ($paragraphs[0] ?? ''), 'article', null, $article->id, $article->screen, $locale);
    }

    /** @return array{body: string, source: string, intent: string|null, help_article_id: int|null, link: array{route: string, label: string}|null, status: string} */
    private function fallback(string $locale): array
    {
        return $this->reply(__('I don\'t have an answer for that yet. Try asking in different words, browse the help articles, or talk to a person.', [], $locale), 'fallback', null, null, null, $locale);
    }

    /** @return array{body: string, source: string, intent: string|null, help_article_id: int|null, link: array{route: string, label: string}|null, status: string} */
    private function reply(string $body, string $source, ?string $intent, ?int $articleId, ?string $screen, string $locale): array
    {
        return [
            'body' => $body,
            'source' => $source,
            'intent' => $intent,
            'help_article_id' => $articleId,
            'link' => $screen === null ? null : ['route' => $screen, 'label' => __(HelpArticle::SCREENS[$screen] ?? $screen, [], $locale)],
            'status' => HelpMessage::READY,
        ];
    }

    private static function day(?string $date, string $locale): string
    {
        if ($date === null) {
            return '';
        }

        return self::localeDay(new CarbonImmutable($date), $locale);
    }

    private static function localeDay(CarbonInterface $day, string $locale): string
    {
        return $day->locale($locale)->isoFormat('LL');
    }

    /** @param  array<string, mixed>  $f */
    private function factLines(array $f, string $locale): string
    {
        $json = json_encode([
            'status' => $f['status'], 'dormant' => $f['dormant'], 'cycle' => $f['cycle'], 'autoship' => $f['autoship'],
            'wallet_cents' => $f['money'], 'payout_checklist_missing' => $f['blockers'], 'latest_books_order' => $f['lastOrder'], 'clothing_rank' => $f['rank'],
            'language' => $locale,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return (string) $json;
    }
}
