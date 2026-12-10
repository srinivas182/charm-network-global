import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';

type T = { en: string; es: string };
interface Article {
    id: number;
    slug: string;
    topic: string;
    title: T;
    body: T;
    keywords: T;
    screen: string | null;
    published: boolean;
    views: number;
    helpful: number;
    unhelpful: number;
}
interface Props {
    tab: 'articles' | 'questions';
    articles: Article[];
    topics: Record<string, string>;
    screens: Record<string, string>;
    stats: Record<string, number | boolean>;
    unanswered: { id: number; question: string; why: string; times: number; at: string | null }[];
}

const empty = (): Omit<Article, 'id' | 'slug' | 'published' | 'views' | 'helpful' | 'unhelpful'> => ({
    topic: 'getting_started',
    title: { en: '', es: '' },
    body: { en: '', es: '' },
    keywords: { en: '', es: '' },
    screen: null,
});

/** A23 · Help center: articles, unanswered questions and feedback. */
export default function AdminHelp(p: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState<number | 'new' | null>(null);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Help center', href: '/admin/help' },
            ]}
        >
            <Head title="Help center" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Help center</h1>
                    <Badge variant="secondary">Screen A23</Badge>
                    <nav className="ml-auto flex gap-1 rounded-lg border p-1">
                        {(
                            [
                                ['articles', `Articles (${p.articles.length})`],
                                ['questions', `Questions to improve (${p.unanswered.length})`],
                            ] as const
                        ).map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/admin/help?tab=${key}`}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm',
                                    p.tab === key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted',
                                )}
                            >
                                {label}
                            </Link>
                        ))}
                    </nav>
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                <InputError message={errors.article ?? errors.reason} />

                <div className="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    {(
                        [
                            ['Questions (30 days)', p.stats.asked],
                            ['From member records', p.stats.fromRecords],
                            ['From articles', p.stats.fromArticles],
                            ['Worded by AI', p.stats.ai],
                            ['Earnings questions declined', p.stats.refused],
                            ['No answer', p.stats.unanswered],
                        ] as const
                    ).map(([label, value]) => (
                        <Card key={label}>
                            <CardContent className="pt-5">
                                <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">{String(value)}</p>
                            </CardContent>
                        </Card>
                    ))}
                </div>
                <p className="text-muted-foreground text-sm">
                    Feedback: {String(p.stats.helpful)} helpful · {String(p.stats.unhelpful)} not helpful. AI wording is{' '}
                    <strong>{p.stats.aiOn ? 'on' : 'off'}</strong>
                    {p.stats.aiOn
                        ? '.'
                        : ' (set it up under Integrations → AI help assistant; without it, answers come from member records and articles).'}
                </p>

                {p.tab === 'questions' ? (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Questions to improve</CardTitle>
                            <CardDescription>
                                Questions from the last 30 days that had no answer or were marked not helpful. Members&apos; names are not shown. Add
                                or improve an article to cover them.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {p.unanswered.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Nothing to improve right now.</p>
                            ) : (
                                <ul className="divide-y">
                                    {p.unanswered.map((q) => (
                                        <li key={q.id} className="flex flex-wrap items-center gap-3 py-2.5 text-sm">
                                            <span className="mr-auto">“{q.question}”</span>
                                            {q.times > 1 && <Badge variant="secondary">asked {q.times} times</Badge>}
                                            <Badge variant="outline">{q.why}</Badge>
                                            {q.at && <span className="text-muted-foreground text-xs">last {formatDateTime(q.at)}</span>}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-3">
                        <Button className="w-fit" onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> New article
                        </Button>
                        {editing === 'new' && <Editor {...p} article={null} onClose={() => setEditing(null)} />}
                        {p.articles.map((a) =>
                            editing === a.id ? (
                                <Editor key={a.id} {...p} article={a} onClose={() => setEditing(null)} />
                            ) : (
                                <ArticleRow key={a.id} a={a} topic={p.topics[a.topic]} onEdit={() => setEditing(a.id)} />
                            ),
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

function ArticleRow({ a, topic, onEdit }: { a: Article; topic: string | undefined; onEdit: () => void }) {
    const [asking, setAsking] = useState(false);
    const [reason, setReason] = useState('');

    return (
        <Card>
            <CardContent className="grid gap-3 pt-5">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="mr-auto min-w-0">
                        <p className="font-medium">{a.title.en}</p>
                        <p className="text-muted-foreground text-xs">
                            {topic} · {a.views} views · {a.helpful} helpful · {a.unhelpful} not helpful
                            {a.title.es === '' && ' · no Spanish yet'}
                        </p>
                    </div>
                    <Badge className={a.published ? 'bg-emerald-700' : 'bg-slate-600'}>{a.published ? 'Published' : 'Hidden'}</Badge>
                    <Button size="sm" variant="outline" onClick={onEdit}>
                        Edit
                    </Button>
                    <Button size="sm" variant="ghost" onClick={() => setAsking(!asking)}>
                        {a.published ? 'Hide' : 'Publish'}
                    </Button>
                </div>
                {asking && (
                    <div className="flex flex-wrap gap-2">
                        <Input
                            aria-label="Reason"
                            placeholder="Reason (kept in the audit log)"
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            className="max-w-sm"
                        />
                        <Button
                            size="sm"
                            disabled={reason.trim().length < 5}
                            onClick={() =>
                                router.put(
                                    `/admin/help/articles/${a.id}/publish`,
                                    { published: !a.published, reason },
                                    { preserveScroll: true, onSuccess: () => setAsking(false) },
                                )
                            }
                        >
                            {a.published ? 'Hide from members' : 'Publish to members'}
                        </Button>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function Editor({ article, topics, screens, onClose }: Props & { article: Article | null; onClose: () => void }) {
    const [f, setF] = useState(
        article ? { topic: article.topic, title: article.title, body: article.body, keywords: article.keywords, screen: article.screen } : empty(),
    );
    const setL = (field: 'title' | 'body' | 'keywords', l: 'en' | 'es', v: string) => setF({ ...f, [field]: { ...f[field], [l]: v } });
    const save = () =>
        article
            ? router.put(`/admin/help/articles/${article.id}`, f, { preserveScroll: true, onSuccess: onClose })
            : router.post('/admin/help/articles', f, { preserveScroll: true, onSuccess: onClose });

    return (
        <Card className="border-primary/40">
            <CardHeader>
                <CardTitle className="text-base">{article ? 'Edit article' : 'New article'}</CardTitle>
                <CardDescription>
                    Write plainly. Do not mention income amounts or results; the wording is checked when you save. Keywords help the assistant find
                    this article.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-3">
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="grid gap-1 text-sm font-medium">
                        Topic
                        <select className="rounded-md border px-3 py-2" value={f.topic} onChange={(e) => setF({ ...f, topic: e.target.value })}>
                            {Object.entries(topics).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="grid gap-1 text-sm font-medium">
                        Button to a screen (optional)
                        <select
                            className="rounded-md border px-3 py-2"
                            value={f.screen ?? ''}
                            onChange={(e) => setF({ ...f, screen: e.target.value || null })}
                        >
                            <option value="">None</option>
                            {Object.entries(screens).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
                <div className="grid gap-3 lg:grid-cols-2">
                    {(['en', 'es'] as const).map((l) => (
                        <div key={l} className="grid content-start gap-2 rounded-lg border p-3">
                            <span className="text-xs font-semibold uppercase">{l === 'en' ? 'English' : 'Español'}</span>
                            <Input
                                aria-label={`Title ${l}`}
                                placeholder="Title"
                                value={f.title[l]}
                                onChange={(e) => setL('title', l, e.target.value)}
                            />
                            <textarea
                                aria-label={`Text ${l}`}
                                className="rounded-md border px-3 py-2 text-sm"
                                rows={7}
                                placeholder="Text"
                                value={f.body[l]}
                                onChange={(e) => setL('body', l, e.target.value)}
                            />
                            <Input
                                aria-label={`Keywords ${l}`}
                                placeholder="Keywords, separated by commas"
                                value={f.keywords[l]}
                                onChange={(e) => setL('keywords', l, e.target.value)}
                            />
                        </div>
                    ))}
                </div>
                <div className="flex gap-2">
                    <Button onClick={save}>{article ? 'Save' : 'Create (hidden until published)'}</Button>
                    <Button variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}
