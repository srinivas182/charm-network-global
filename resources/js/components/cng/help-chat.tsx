import { Button } from '@/components/ui/button';
import { getJson, HttpError, postJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { ArrowLeft, ArrowRight, BookOpen, LifeBuoy, ListChecks, Send, ThumbsDown, ThumbsUp } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface ChatMessage {
    id: number;
    role: 'user' | 'assistant';
    body: string;
    source: string | null;
    pending: boolean;
    helpful: boolean | null;
    article: string | null;
    link: { url: string; label: string } | null;
}

const SUGGESTIONS = ['When will my commissions be paid?', 'When does my cycle reset?', 'Where is my book?', 'Why can’t I be paid yet?'];

/** The help assistant conversation, used in the Help panel and on the help center page. */
export default function HelpChat({ onOpenArticle, className }: { onOpenArticle?: (slug: string) => void; className?: string }) {
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [question, setQuestion] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [handOff, setHandOff] = useState<'closed' | 'open' | 'sent'>('closed');
    const [note, setNote] = useState('');
    const [sentMessage, setSentMessage] = useState('');
    // Test observation 27 Dec: after a common question there was no way back to pick another one.
    const [topics, setTopics] = useState(false);
    const end = useRef<HTMLDivElement>(null);

    const load = useCallback(async () => {
        const data = await getJson<{ messages: ChatMessage[] }>('/help/conversation');
        setMessages(data.messages);
    }, []);

    useEffect(() => {
        load().catch(() => undefined);
    }, [load]);

    // Answers worded in the background: check again until they are ready.
    const pending = messages.some((m) => m.pending);
    useEffect(() => {
        if (!pending) return;
        const timer = window.setTimeout(() => load().catch(() => undefined), 1500);
        return () => window.clearTimeout(timer);
    }, [pending, messages, load]);

    useEffect(() => {
        end.current?.scrollIntoView({ block: 'end' });
    }, [messages]);

    const ask = async (text: string) => {
        if (text.trim().length < 3 || busy) return;
        setBusy(true);
        setError(null);
        try {
            const data = await postJson<{ messages: ChatMessage[] }>('/help/ask', { question: text });
            setMessages(data.messages);
            setQuestion('');
            setHandOff('closed');
            setTopics(false);
        } catch (e) {
            setError(e instanceof HttpError ? (e.errors.question?.[0] ?? e.message) : __('Something went wrong. Please try again.'));
        } finally {
            setBusy(false);
        }
    };

    const rate = async (m: ChatMessage, helpful: boolean) => {
        setMessages((all) => all.map((x) => (x.id === m.id ? { ...x, helpful } : x)));
        await postJson(`/help/messages/${m.id}/feedback`, { helpful }).catch(() => undefined);
    };

    const sendToPerson = async () => {
        setBusy(true);
        try {
            const data = await postJson<{ message: string }>('/help/hand-off', { note });
            setSentMessage(data.message);
            setHandOff('sent');
            setMessages([]);
        } catch (e) {
            setError(e instanceof HttpError ? (e.errors.note?.[0] ?? e.message) : __('Something went wrong. Please try again.'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className={cn('flex min-h-0 flex-col', className)}>
            <div className="min-h-0 flex-1 space-y-3 overflow-y-auto p-1" aria-live="polite">
                {messages.length === 0 && handOff !== 'sent' && (
                    <div className="grid gap-3">
                        <p className="text-muted-foreground text-sm">
                            {__(
                                'Ask about your account, orders, commissions, or how something works. I answer from your own records and CNG’s help articles.',
                            )}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {SUGGESTIONS.map((s) => (
                                <button
                                    key={s}
                                    type="button"
                                    onClick={() => ask(__(s))}
                                    className="hover:bg-accent rounded-full border px-3 py-1.5 text-left text-sm"
                                >
                                    {__(s)}
                                </button>
                            ))}
                        </div>
                    </div>
                )}
                {handOff === 'sent' && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{sentMessage}</p>
                )}
                {messages.map((m) =>
                    m.role === 'user' ? (
                        <div key={m.id} className="flex justify-end">
                            <p className="bg-primary text-primary-foreground max-w-[85%] rounded-2xl rounded-br-sm px-3.5 py-2 text-sm">{m.body}</p>
                        </div>
                    ) : (
                        <div key={m.id} className="grid max-w-[92%] gap-2">
                            <div className="bg-card rounded-2xl rounded-bl-sm border px-3.5 py-2.5 text-sm leading-relaxed">
                                {m.pending ? (
                                    <span className="text-muted-foreground inline-flex items-center gap-1" aria-label={__('Writing an answer')}>
                                        <span className="bg-muted-foreground size-1.5 animate-bounce rounded-full" />
                                        <span className="bg-muted-foreground size-1.5 animate-bounce rounded-full [animation-delay:150ms]" />
                                        <span className="bg-muted-foreground size-1.5 animate-bounce rounded-full [animation-delay:300ms]" />
                                    </span>
                                ) : (
                                    <p className="whitespace-pre-line">{m.body}</p>
                                )}
                            </div>
                            {!m.pending && (
                                <div className="flex flex-wrap items-center gap-2 text-xs">
                                    {m.link && (
                                        <a href={m.link.url} className="text-primary inline-flex items-center gap-1 font-medium hover:underline">
                                            {__('Open :screen', { screen: m.link.label })} <ArrowRight className="size-3.5" aria-hidden />
                                        </a>
                                    )}
                                    {m.article && onOpenArticle && (
                                        <button
                                            type="button"
                                            onClick={() => onOpenArticle(m.article!)}
                                            className="text-primary inline-flex items-center gap-1 font-medium hover:underline"
                                        >
                                            <BookOpen className="size-3.5" aria-hidden /> {__('Read the full article')}
                                        </button>
                                    )}
                                    {m.article && !onOpenArticle && (
                                        <a
                                            href={`/help?article=${m.article}`}
                                            className="text-primary inline-flex items-center gap-1 font-medium hover:underline"
                                        >
                                            <BookOpen className="size-3.5" aria-hidden /> {__('Read the full article')}
                                        </a>
                                    )}
                                    <span className="text-muted-foreground ml-auto inline-flex items-center gap-1">
                                        {m.helpful === null ? (
                                            <>
                                                {__('Helpful?')}
                                                <button
                                                    type="button"
                                                    onClick={() => rate(m, true)}
                                                    className="hover:text-foreground rounded p-1"
                                                    aria-label={__('Yes, helpful')}
                                                >
                                                    <ThumbsUp className="size-3.5" />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => rate(m, false)}
                                                    className="hover:text-foreground rounded p-1"
                                                    aria-label={__('Not helpful')}
                                                >
                                                    <ThumbsDown className="size-3.5" />
                                                </button>
                                            </>
                                        ) : (
                                            __('Thanks for the feedback.')
                                        )}
                                    </span>
                                </div>
                            )}
                        </div>
                    ),
                )}
                <div ref={end} />
            </div>

            <div className="grid gap-2 border-t pt-3">
                {error && <p className="text-destructive text-sm">{error}</p>}
                {handOff === 'open' ? (
                    <div className="grid gap-2 rounded-lg border p-3">
                        <p className="text-sm font-medium">{__('Talk to a person')}</p>
                        <p className="text-muted-foreground text-xs">
                            {__('We send this conversation to our support team. They reply by email, usually within one working day.')}
                        </p>
                        <textarea
                            aria-label={__('Anything to add?')}
                            placeholder={__('Anything to add? (optional)')}
                            className="rounded-md border px-3 py-2 text-sm"
                            rows={2}
                            maxLength={1000}
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                        />
                        <div className="flex gap-2">
                            <Button size="sm" onClick={sendToPerson} disabled={busy}>
                                {__('Send to support')}
                            </Button>
                            <Button size="sm" variant="ghost" onClick={() => setHandOff('closed')}>
                                {__('Cancel')}
                            </Button>
                        </div>
                    </div>
                ) : (
                    <form
                        className="flex gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            ask(question);
                        }}
                    >
                        <input
                            aria-label={__('Your question')}
                            placeholder={__('Ask a question…')}
                            className="border-input bg-background focus-visible:ring-ring min-w-0 flex-1 rounded-md border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none"
                            maxLength={500}
                            value={question}
                            onChange={(e) => setQuestion(e.target.value)}
                        />
                        <Button type="submit" size="icon" disabled={busy || question.trim().length < 3} aria-label={__('Send')}>
                            <Send className="size-4" />
                        </Button>
                    </form>
                )}
                {(messages.length > 0 || handOff === 'sent') && topics && (
                    <div className="grid gap-2 rounded-lg border p-2" role="group" aria-label={__('Common questions')}>
                        <div className="flex items-center justify-between">
                            <p className="text-xs font-medium">{__('Common questions')}</p>
                            <button
                                type="button"
                                onClick={() => setTopics(false)}
                                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-xs"
                            >
                                <ArrowLeft className="size-3.5" aria-hidden /> {__('Back')}
                            </button>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {SUGGESTIONS.map((s) => (
                                <button
                                    key={s}
                                    type="button"
                                    disabled={busy}
                                    onClick={() => ask(__(s))}
                                    className="hover:bg-accent rounded-full border px-3 py-1.5 text-left text-sm"
                                >
                                    {__(s)}
                                </button>
                            ))}
                        </div>
                    </div>
                )}
                {(messages.length > 0 || handOff === 'sent') && handOff !== 'open' && (
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                        {!topics && (
                            <button
                                type="button"
                                onClick={() => setTopics(true)}
                                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs"
                            >
                                <ListChecks className="size-3.5" aria-hidden /> {__('Choose another common question')}
                            </button>
                        )}
                        {handOff === 'closed' && (
                            <button
                                type="button"
                                onClick={() => setHandOff('open')}
                                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs"
                            >
                                <LifeBuoy className="size-3.5" aria-hidden /> {__('Talk to a person')}
                            </button>
                        )}
                    </div>
                )}
                <p className="text-muted-foreground text-[11px]">
                    {__('The assistant never predicts earnings. Answers can be wrong; your records on each screen are the final word.')}
                </p>
            </div>
        </div>
    );
}
