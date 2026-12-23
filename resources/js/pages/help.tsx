import HelpChat from '@/components/cng/help-chat';
import ReturnsCard from '@/components/cng/returns-address';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { getJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, BookOpen, Search } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Topic {
    key: string;
    label: string;
    articles: { slug: string; title: string }[];
}
interface Article {
    slug: string;
    title: string;
    body: string;
    link: { url: string; label: string } | null;
}

/** D23 · Help center: the help assistant and CNG's help articles. */
export default function Help({ topics, open }: { topics: Topic[]; open: string | null }) {
    const [article, setArticle] = useState<Article | null>(null);
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<{ slug: string; title: string }[] | null>(null);

    const openArticle = (slug: string) => {
        getJson<Article>(`/help/articles/${slug}`)
            .then(setArticle)
            .catch(() => undefined);
    };

    useEffect(() => {
        if (open) openArticle(open);
    }, [open]);

    useEffect(() => {
        if (query.trim().length < 3) {
            setResults(null);
            return;
        }
        const timer = window.setTimeout(() => {
            getJson<{ results: { slug: string; title: string }[] }>(`/help/search?q=${encodeURIComponent(query)}`)
                .then((d) => setResults(d.results))
                .catch(() => undefined);
        }, 300);
        return () => window.clearTimeout(timer);
    }, [query]);

    return (
        <AppLayout breadcrumbs={[{ title: __('Help center'), href: '/help' }]}>
            <Head title={__('Help center')} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-end gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">{__('Help center')}</h1>
                        <p className="text-muted-foreground text-sm">
                            {__(
                                'Ask the assistant, or browse the articles. Still stuck? Talk to a person from the chat, or open a ticket in Support.',
                            )}
                        </p>
                    </div>
                    <Link href="/support" className="text-primary ml-auto text-sm font-medium underline underline-offset-4">
                        {__('Support tickets')}
                    </Link>
                </div>

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_26rem]">
                    <div className="grid content-start gap-4">
                        {article ? (
                            <Card>
                                <CardHeader>
                                    <Button variant="ghost" size="sm" className="w-fit" onClick={() => setArticle(null)}>
                                        <ArrowLeft className="size-4" /> {__('All articles')}
                                    </Button>
                                    <CardTitle className="text-xl">{article.title}</CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-4">
                                    <p className="leading-relaxed whitespace-pre-line">{article.body}</p>
                                    {article.link && (
                                        <Button asChild className="w-fit">
                                            <a href={article.link.url}>
                                                {__('Open :screen', { screen: article.link.label })} <ArrowRight className="size-4" />
                                            </a>
                                        </Button>
                                    )}
                                </CardContent>
                            </Card>
                        ) : (
                            <>
                                <label className="relative block">
                                    <span className="sr-only">{__('Search the help articles')}</span>
                                    <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden />
                                    <input
                                        placeholder={__('Search the help articles')}
                                        className="border-input bg-background focus-visible:ring-ring w-full rounded-lg border py-2.5 pr-3 pl-9 text-sm focus-visible:ring-2 focus-visible:outline-none"
                                        value={query}
                                        onChange={(e) => setQuery(e.target.value)}
                                    />
                                </label>
                                {results !== null && (
                                    <Card>
                                        <CardContent className="pt-6">
                                            {results.length === 0 ? (
                                                <p className="text-muted-foreground text-sm">{__('No articles match. Try the assistant.')}</p>
                                            ) : (
                                                <ArticleList articles={results} onOpen={openArticle} />
                                            )}
                                        </CardContent>
                                    </Card>
                                )}
                                <div className="grid gap-4 md:grid-cols-2">
                                    {topics.map((t) => (
                                        <Card key={t.key}>
                                            <CardHeader>
                                                <CardTitle className="text-base">{__(t.label)}</CardTitle>
                                            </CardHeader>
                                            <CardContent>
                                                <ArticleList articles={t.articles} onOpen={openArticle} />
                                            </CardContent>
                                        </Card>
                                    ))}
                                </div>
                                <ReturnsCard />
                            </>
                        )}
                    </div>

                    <Card className="flex h-[34rem] flex-col lg:sticky lg:top-4">
                        <CardHeader>
                            <CardTitle className="text-base">{__('Help assistant')}</CardTitle>
                            <CardDescription>{__('Answers about your account in seconds.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="flex min-h-0 flex-1 flex-col">
                            <HelpChat className="min-h-0 flex-1" onOpenArticle={openArticle} />
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}

function ArticleList({ articles, onOpen }: { articles: { slug: string; title: string }[]; onOpen: (slug: string) => void }) {
    return (
        <ul className="grid gap-1">
            {articles.map((a) => (
                <li key={a.slug}>
                    <button
                        type="button"
                        onClick={() => onOpen(a.slug)}
                        className="hover:bg-muted flex w-full items-start gap-2 rounded-md px-2 py-1.5 text-left text-sm"
                    >
                        <BookOpen className="text-primary mt-0.5 size-4 shrink-0" aria-hidden /> {a.title}
                    </button>
                </li>
            ))}
        </ul>
    );
}
