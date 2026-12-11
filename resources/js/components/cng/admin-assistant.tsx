import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { Link } from '@inertiajs/react';
import { ArrowRight, Loader2, SendHorizontal, Sparkles } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface Answer {
    answer: string;
    facts: { label: string; value: string }[];
    links: { label: string; url: string }[];
    suggestions: string[];
}
type Turn = { question: string; reply: Answer | null; error?: string };

function csrf(): string {
    return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
}

/** A27 · "Ask" button on Super Admin pages: business questions answered from live figures, read-only. */
export default function AdminAssistant() {
    const [open, setOpen] = useState(false);
    const [question, setQuestion] = useState('');
    const [turns, setTurns] = useState<Turn[]>([]);
    const [busy, setBusy] = useState(false);
    const [suggestions, setSuggestions] = useState<string[]>([]);
    const bottom = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open || suggestions.length) return;
        fetch('/admin/assistant/suggestions', { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then((j: { suggestions: string[] }) => setSuggestions(j.suggestions))
            .catch(() => undefined);
    }, [open, suggestions.length]);

    useEffect(() => {
        bottom.current?.scrollIntoView({ behavior: 'smooth' });
    }, [turns]);

    const ask = async (q: string) => {
        const text = q.trim();
        if (!text || busy) return;
        setQuestion('');
        setBusy(true);
        setTurns((t) => [...t, { question: text, reply: null }]);
        try {
            const res = await fetch('/admin/assistant', {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
                credentials: 'same-origin',
                body: JSON.stringify({ question: text }),
            });
            if (!res.ok)
                throw new Error(
                    res.status === 429 ? 'Too many questions. Please wait a minute.' : 'The assistant could not answer. Please try again.',
                );
            const reply = (await res.json()) as Answer;
            setTurns((t) => t.map((turn, i) => (i === t.length - 1 ? { ...turn, reply } : turn)));
        } catch (e) {
            setTurns((t) => t.map((turn, i) => (i === t.length - 1 ? { ...turn, error: (e as Error).message } : turn)));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <button
                    type="button"
                    className="fixed right-4 bottom-[calc(5rem+env(safe-area-inset-bottom))] z-40 inline-flex items-center gap-2 rounded-full bg-[#231F20] px-4 py-3 text-sm font-semibold text-white shadow-lg hover:bg-black md:bottom-4 print:hidden"
                >
                    <Sparkles className="size-5 text-[#ff8a8a]" aria-hidden /> Ask
                </button>
            </SheetTrigger>
            <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="border-b p-4">
                    <SheetTitle>Business assistant</SheetTitle>
                    <SheetDescription>
                        Live answers about members, sales, commissions and problems, limited to what your role can see. It never changes anything.
                    </SheetDescription>
                </SheetHeader>
                <div className="cng-scroll flex-1 space-y-4 overflow-y-auto p-4">
                    {turns.length === 0 && (
                        <div className="space-y-2">
                            <p className="text-muted-foreground text-sm">Try asking:</p>
                            <div className="flex flex-wrap gap-2">
                                {suggestions.map((s) => (
                                    <button
                                        key={s}
                                        type="button"
                                        onClick={() => ask(s)}
                                        className="hover:bg-muted rounded-full border px-3 py-1.5 text-left text-sm"
                                    >
                                        {s}
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}
                    {turns.map((t, i) => (
                        <div key={i} className="space-y-2">
                            <p className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-[#990000] px-3.5 py-2 text-sm text-white">
                                {t.question}
                            </p>
                            {t.error ? (
                                <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{t.error}</p>
                            ) : !t.reply ? (
                                <p className="text-muted-foreground inline-flex items-center gap-2 text-sm">
                                    <Loader2 className="size-4 animate-spin" /> Checking the figures…
                                </p>
                            ) : (
                                <div className="bg-muted/50 space-y-3 rounded-2xl rounded-bl-sm border p-3.5 text-sm">
                                    <p className="leading-relaxed">{t.reply.answer}</p>
                                    {t.reply.facts.length > 0 && (
                                        <dl className="divide-y rounded-lg border bg-white">
                                            {t.reply.facts.map((f, j) => (
                                                <div key={j} className="flex justify-between gap-3 px-3 py-2">
                                                    <dt className="text-muted-foreground">{f.label}</dt>
                                                    <dd className="font-semibold tabular-nums">{f.value}</dd>
                                                </div>
                                            ))}
                                        </dl>
                                    )}
                                    {t.reply.links.length > 0 && (
                                        <div className="flex flex-wrap gap-2">
                                            {t.reply.links.map((l) => (
                                                <Link
                                                    key={l.url + l.label}
                                                    href={l.url}
                                                    onClick={() => setOpen(false)}
                                                    className="inline-flex items-center gap-1 text-sm font-medium text-[#990000] hover:underline"
                                                >
                                                    {l.label} <ArrowRight className="size-3.5" />
                                                </Link>
                                            ))}
                                        </div>
                                    )}
                                    {t.reply.suggestions.length > 0 && (
                                        <div className="flex flex-wrap gap-2">
                                            {t.reply.suggestions.map((s) => (
                                                <button
                                                    key={s}
                                                    type="button"
                                                    onClick={() => ask(s)}
                                                    className="hover:bg-muted rounded-full border bg-white px-3 py-1 text-left text-xs"
                                                >
                                                    {s}
                                                </button>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    ))}
                    <div ref={bottom} />
                </div>
                <form
                    className="flex gap-2 border-t p-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void ask(question);
                    }}
                >
                    <input
                        value={question}
                        onChange={(e) => setQuestion(e.target.value)}
                        maxLength={300}
                        placeholder="e.g. What do we owe members?"
                        aria-label="Your question"
                        className="border-input bg-background focus-visible:ring-ring/40 h-10 min-w-0 flex-1 rounded-md border px-3 text-sm outline-none focus-visible:ring-2"
                    />
                    <Button type="submit" size="icon" className="size-10" disabled={busy || question.trim().length < 2} aria-label="Ask">
                        {busy ? <Loader2 className="animate-spin" /> : <SendHorizontal />}
                    </Button>
                </form>
            </SheetContent>
        </Sheet>
    );
}
