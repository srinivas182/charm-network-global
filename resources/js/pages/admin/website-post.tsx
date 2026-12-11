import MediaPicker from '@/components/cng/cms/editor/media-picker';
import RichTextEditor from '@/components/cng/cms/editor/rich-text-editor';
import { type MediaItem, type PostVersion } from '@/components/cng/cms/types';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, ExternalLink, Globe, Languages, Loader2, Save } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

type Content = { en: PostVersion; es: PostVersion | null };
interface Props {
    post: {
        id: number;
        slug: string;
        category: string | null;
        author: string;
        cover: string | null;
        draft: Content;
        published: boolean;
        changes: boolean;
        publishedAt: string | null;
        url: string;
    };
    categories: string[];
    media: MediaItem[];
    claims: { field: string; category: string; phrase: string }[];
}

/** A26 · Write one blog post. */
export default function WebsitePost({ post, categories, media, claims }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const initial = () => ({ content: post.draft, slug: post.slug, category: post.category ?? '', author: post.author, cover: post.cover ?? '' });
    const [state, setState] = useState(initial);
    const [lang, setLang] = useState<'en' | 'es'>('en');
    const [library, setLibrary] = useState(media);
    const [saving, setSaving] = useState<false | 'save' | 'publish'>(false);
    const baseline = useRef(JSON.stringify(initial()));

    useEffect(() => {
        const next = initial();
        setState(next);
        baseline.current = JSON.stringify(next);
    }, [post.draft, post.slug, post.category, post.cover]); // eslint-disable-line react-hooks/exhaustive-deps

    const dirty = JSON.stringify(state) !== baseline.current;
    useEffect(() => {
        const warn = (e: BeforeUnloadEvent) => dirty && e.preventDefault();
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const version = lang === 'en' ? state.content.en : state.content.es;
    const setVersion = (v: PostVersion) => setState((s) => ({ ...s, content: lang === 'en' ? { ...s.content, en: v } : { ...s.content, es: v } }));

    const save = (publish: boolean) => {
        if (publish && !window.confirm(post.published ? 'Publish these changes?' : 'Publish this post? It appears on the blog straight away.'))
            return;
        setSaving(publish ? 'publish' : 'save');
        router.put(
            route('admin.website.post.update', post.id),
            {
                content: state.content,
                slug: state.slug,
                category: state.category,
                author_name: state.author,
                cover: state.cover,
                publish,
            } as unknown as Parameters<typeof router.put>[1],
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Website & blog', href: '/admin/website?tab=blog' },
                { title: state.content.en.title || 'Post', href: route('admin.website.post', post.id) },
            ]}
        >
            <Head title={`Edit · ${state.content.en.title}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <Link
                        href="/admin/website?tab=blog"
                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm"
                    >
                        <ArrowLeft className="size-4" /> Blog
                    </Link>
                    <h1 className="min-w-0 truncate text-2xl font-semibold tracking-tight">{state.content.en.title || 'Untitled post'}</h1>
                    {!post.published ? (
                        <Badge variant="secondary">Draft</Badge>
                    ) : post.changes || dirty ? (
                        <Badge className="bg-amber-100 text-amber-900 hover:bg-amber-100">Live · changes not published</Badge>
                    ) : (
                        <Badge className="bg-emerald-100 text-emerald-900 hover:bg-emerald-100">Live</Badge>
                    )}
                    <div className="ml-auto flex flex-wrap items-center gap-2">
                        {post.published && (
                            <a
                                href={post.url}
                                target="_blank"
                                rel="noopener"
                                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm"
                            >
                                <ExternalLink className="size-4" /> View live
                            </a>
                        )}
                        <Button variant="outline" onClick={() => save(false)} disabled={!!saving || !dirty}>
                            {saving === 'save' ? <Loader2 className="animate-spin" /> : <Save />} Save draft
                        </Button>
                        <Button onClick={() => save(true)} disabled={!!saving || (!dirty && !post.changes && post.published)}>
                            {saving === 'publish' ? <Loader2 className="animate-spin" /> : <Globe />} {post.published ? 'Publish changes' : 'Publish'}
                        </Button>
                    </div>
                </div>

                {errors.content && <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">{errors.content}</p>}
                {claims.length > 0 && (
                    <div className="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                        <p className="flex items-center gap-2 font-semibold">
                            <AlertTriangle className="size-4" /> Please check these words before publishing
                        </p>
                        <ul className="mt-2 list-disc pl-5">
                            {claims.map((c, i) => (
                                <li key={i}>
                                    <strong>{c.category}</strong>: “{c.phrase}”
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <div className="min-w-0 space-y-4">
                        <nav className="bg-muted inline-flex items-center rounded-lg p-0.5" aria-label="Language">
                            <Languages className="text-muted-foreground mx-1.5 size-4" aria-hidden="true" />
                            {(['en', 'es'] as const).map((l) => (
                                <button
                                    key={l}
                                    type="button"
                                    onClick={() => setLang(l)}
                                    aria-pressed={lang === l}
                                    className={cn(
                                        'rounded-md px-3 py-1.5 text-sm font-medium',
                                        lang === l ? 'bg-background shadow-sm' : 'text-muted-foreground',
                                    )}
                                >
                                    {l === 'en' ? 'English' : 'Español'}
                                    {l === 'es' && !state.content.es && <span className="text-muted-foreground ml-1 text-xs">(none)</span>}
                                </button>
                            ))}
                        </nav>
                        {!version ? (
                            <Card>
                                <CardContent className="flex flex-wrap items-center gap-3 pt-6">
                                    <p className="text-muted-foreground text-sm">No Spanish version. Spanish readers see the English post.</p>
                                    <Button onClick={() => setState((s) => ({ ...s, content: { ...s.content, es: structuredClone(s.content.en) } }))}>
                                        Copy English to translate
                                    </Button>
                                </CardContent>
                            </Card>
                        ) : (
                            <Card>
                                <CardContent className="grid gap-5 pt-6">
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="post-title">Title</Label>
                                        <Input
                                            id="post-title"
                                            className="h-11 text-lg font-semibold"
                                            value={version.title}
                                            maxLength={140}
                                            onChange={(e) => setVersion({ ...version, title: e.target.value })}
                                        />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <div className="flex justify-between">
                                            <Label htmlFor="excerpt">Summary</Label>
                                            <span className="text-muted-foreground text-xs">{version.excerpt.length}/300</span>
                                        </div>
                                        <textarea
                                            id="excerpt"
                                            rows={2}
                                            maxLength={300}
                                            value={version.excerpt}
                                            onChange={(e) => setVersion({ ...version, excerpt: e.target.value })}
                                            className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                                        />
                                        <p className="text-muted-foreground text-xs">Shown on the blog list and when shared.</p>
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label>Post</Label>
                                        <RichTextEditor
                                            value={version.body}
                                            onChange={(body) => setVersion({ ...version, body })}
                                            minHeight="22rem"
                                            label="Post"
                                        />
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="seo-title">Search engine title</Label>
                                            <Input
                                                id="seo-title"
                                                value={version.seo_title}
                                                maxLength={70}
                                                placeholder={version.title}
                                                onChange={(e) => setVersion({ ...version, seo_title: e.target.value })}
                                            />
                                        </div>
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="seo-desc">Search engine description</Label>
                                            <Input
                                                id="seo-desc"
                                                value={version.seo_description}
                                                maxLength={170}
                                                onChange={(e) => setVersion({ ...version, seo_description: e.target.value })}
                                            />
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    <div className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Cover picture</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <MediaPicker
                                    value={state.cover}
                                    onChange={(cover) => setState((s) => ({ ...s, cover }))}
                                    library={library}
                                    onUploaded={(m) => setLibrary((l) => [m, ...l])}
                                    label="Cover picture"
                                />
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Details</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="category">Category</Label>
                                    <Input
                                        id="category"
                                        list="categories"
                                        value={state.category}
                                        maxLength={60}
                                        placeholder="News, Stories, Tips…"
                                        onChange={(e) => setState((s) => ({ ...s, category: e.target.value }))}
                                    />
                                    <datalist id="categories">
                                        {categories.map((c) => (
                                            <option key={c} value={c} />
                                        ))}
                                    </datalist>
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="author">Author</Label>
                                    <Input
                                        id="author"
                                        value={state.author}
                                        maxLength={80}
                                        onChange={(e) => setState((s) => ({ ...s, author: e.target.value }))}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="post-slug">Web address</Label>
                                    <div className="flex items-center">
                                        <span className="text-muted-foreground bg-muted rounded-l-md border border-r-0 px-2 py-2 text-xs">
                                            /blog/
                                        </span>
                                        <Input
                                            id="post-slug"
                                            className="rounded-l-none"
                                            value={state.slug}
                                            onChange={(e) =>
                                                setState((s) => ({ ...s, slug: e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '') }))
                                            }
                                        />
                                    </div>
                                    <InputError message={errors.slug} />
                                </div>
                                <div className="flex flex-wrap gap-2 border-t pt-4">
                                    {post.published && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                window.confirm('Take this post off the blog?') &&
                                                router.post(route('admin.website.post.unpublish', post.id), {}, { preserveScroll: true })
                                            }
                                        >
                                            Take offline
                                        </Button>
                                    )}
                                    <Button
                                        variant="destructive"
                                        size="sm"
                                        onClick={() =>
                                            window.confirm('Delete this post for good?') &&
                                            router.delete(route('admin.website.post.destroy', post.id))
                                        }
                                    >
                                        Delete
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
