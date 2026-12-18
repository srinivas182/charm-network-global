import { BlockView } from '@/components/cng/cms/blocks';
import BlockEditor from '@/components/cng/cms/editor/block-editor';
import { SCHEMA } from '@/components/cng/cms/editor/block-schema';
import ScaledPreview from '@/components/cng/cms/editor/scaled-preview';
import { type BlockType, type MediaItem, type PageVersion, type SiteChromeProps } from '@/components/cng/cms/types';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, ExternalLink, Eye, Globe, Languages, Loader2, Monitor, Save, Smartphone } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

type Content = { en: PageVersion; es: PageVersion | null };
interface PageProps {
    id: number;
    slug: string;
    kind: 'home' | 'page' | 'legal';
    url: string;
    draft: Content;
    published: boolean;
    changes: boolean;
    nav: 'none' | 'header' | 'footer';
    navOrder: number;
    needsReview: boolean;
    publishedAt: string | null;
    updated: string;
}
interface Props {
    page: PageProps;
    blockTypes: { type: BlockType; label: string }[];
    icons: string[];
    media: MediaItem[];
    claims: { field: string; category: string; phrase: string }[];
    preview: SiteChromeProps;
}

const emptyVersion = (title = ''): PageVersion => ({ title, seo_title: '', seo_description: '', blocks: [] });

/** A26 · Edit one website page: blocks (drag and drop), languages, settings, publishing. */
export default function WebsitePageEditor({ page, blockTypes, media, claims, preview }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [content, setContent] = useState<Content>(page.draft);
    const [slug, setSlug] = useState(page.slug);
    const [nav, setNav] = useState(page.nav);
    const [navOrder, setNavOrder] = useState(page.navOrder);
    const [lang, setLang] = useState<'en' | 'es'>('en');
    const [tab, setTab] = useState<'blocks' | 'settings'>('blocks');
    const [focused, setFocused] = useState<string | null>(null);
    const [library, setLibrary] = useState(media);
    const [saving, setSaving] = useState<false | 'save' | 'publish'>(false);
    const [view, setView] = useState<'desktop' | 'phone'>('desktop');
    const [slugProblem, setSlugProblem] = useState<string | null>(null);
    const baseline = useRef(JSON.stringify([page.draft, page.slug, page.nav, page.navOrder]));

    // After a save the server sends the stored (cleaned) draft back: start from it again.
    useEffect(() => {
        setContent(page.draft);
        setSlug(page.slug);
        setNav(page.nav);
        setNavOrder(page.navOrder);
        baseline.current = JSON.stringify([page.draft, page.slug, page.nav, page.navOrder]);
    }, [page.updated]); // eslint-disable-line react-hooks/exhaustive-deps

    const dirty = JSON.stringify([content, slug, nav, navOrder]) !== baseline.current;
    // Nothing saved yet, or unsaved changes: the saved draft would be empty or out of date (test observation).
    const savedEmpty = Object.values(page.draft as Record<string, PageVersion | undefined>).every((v) => !v || v.blocks.length === 0);
    const previewOff = savedEmpty || dirty;

    useEffect(() => {
        const warn = (e: BeforeUnloadEvent) => {
            if (dirty) e.preventDefault();
        };
        window.addEventListener('beforeunload', warn);
        const off = router.on('before', (e) => {
            const method = String(e.detail.visit.method).toLowerCase();
            if (dirty && method === 'get' && !window.confirm('You have changes that are not saved. Leave without saving?')) e.preventDefault();
        });
        return () => {
            window.removeEventListener('beforeunload', warn);
            off();
        };
    }, [dirty]);

    // Check the address while typing.
    useEffect(() => {
        if (page.kind === 'home' || slug === page.slug) return setSlugProblem(null);
        const t = setTimeout(async () => {
            const res = await fetch(`/admin/website/slug-check?kind=page&ignore=${page.id}&slug=${encodeURIComponent(slug)}`, {
                headers: { Accept: 'application/json' },
            });
            setSlugProblem(((await res.json()) as { problem: string | null }).problem);
        }, 350);
        return () => clearTimeout(t);
    }, [slug, page.id, page.kind, page.slug]);

    const version = lang === 'en' ? content.en : content.es;
    const setVersion = (v: PageVersion) => setContent((c) => (lang === 'en' ? { ...c, en: v } : { ...c, es: v }));

    const save = (publish: boolean) => {
        if (
            publish &&
            !window.confirm(
                page.published ? 'Publish these changes? Visitors will see them straight away.' : 'Publish this page? It goes live straight away.',
            )
        )
            return;
        setSaving(publish ? 'publish' : 'save');
        router.put(
            route('admin.website.page.update', page.id),
            { content, slug, nav, nav_order: navOrder, publish } as unknown as Parameters<typeof router.put>[1],
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    const post = (action: 'unpublish' | 'discard' | 'reviewed', confirmText: string, needsReason = false) => {
        if (!window.confirm(confirmText)) return;
        let reason: string | null = null;
        if (needsReason) {
            reason = window.prompt('Note for the audit log (who reviewed it and when)');
            if (!reason) return;
        }
        router.post(route(`admin.website.page.${action}`, page.id), reason ? { reason } : {}, { preserveScroll: true });
    };

    const status = !page.published ? (
        <Badge variant="secondary">Draft · not online</Badge>
    ) : page.changes || dirty ? (
        <Badge className="bg-amber-100 text-amber-900 hover:bg-amber-100">Live · changes not published</Badge>
    ) : (
        <Badge className="bg-emerald-100 text-emerald-900 hover:bg-emerald-100">Live</Badge>
    );

    const allowed = useMemo(() => (Object.keys(SCHEMA) as BlockType[]).filter((t) => blockTypes.some((b) => b.type === t)), [blockTypes]);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Website & blog', href: '/admin/website' },
                { title: content.en.title || page.slug, href: route('admin.website.page', page.id) },
            ]}
        >
            <Head title={`Edit · ${content.en.title}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                {/* Title bar */}
                <div className="flex flex-wrap items-center gap-3">
                    <Link href="/admin/website" className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm">
                        <ArrowLeft className="size-4" /> Website
                    </Link>
                    <h1 className="min-w-0 truncate text-2xl font-semibold tracking-tight">{content.en.title || 'Untitled page'}</h1>
                    {status}
                    {page.kind === 'legal' && page.needsReview && (
                        <Badge className="bg-red-100 text-red-900 hover:bg-red-100">Counsel review needed</Badge>
                    )}
                    <div className="ml-auto flex flex-wrap items-center gap-2">
                        {previewOff ? (
                            <span
                                className="text-muted-foreground/60 inline-flex cursor-not-allowed items-center gap-1 text-sm"
                                title={savedEmpty ? 'Add a block and save the draft first' : 'Save the draft to preview your latest changes'}
                            >
                                <Eye className="size-4" /> Preview saved draft
                            </span>
                        ) : (
                            <a
                                href={route('admin.website.page.preview', page.id)}
                                target="_blank"
                                rel="noopener"
                                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm"
                            >
                                <Eye className="size-4" /> Preview saved draft
                            </a>
                        )}
                        {page.published && (
                            <a
                                href={page.url}
                                target="_blank"
                                rel="noopener"
                                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm"
                            >
                                <ExternalLink className="size-4" /> View live
                            </a>
                        )}
                        <Button variant="outline" onClick={() => save(false)} disabled={!!saving || !dirty || !!slugProblem}>
                            {saving === 'save' ? <Loader2 className="animate-spin" /> : <Save />} Save draft
                        </Button>
                        <Button onClick={() => save(true)} disabled={!!saving || !!slugProblem || (!dirty && !page.changes && page.published)}>
                            {saving === 'publish' ? <Loader2 className="animate-spin" /> : <Globe />} {page.published ? 'Publish changes' : 'Publish'}
                        </Button>
                    </div>
                </div>

                {errors.content && (
                    <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900" role="alert">
                        {errors.content}
                    </p>
                )}
                {claims.length > 0 && (
                    <div className="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950" role="status">
                        <p className="flex items-center gap-2 font-semibold">
                            <AlertTriangle className="size-4" /> Please check these words before publishing
                        </p>
                        <ul className="mt-2 list-disc space-y-1 pl-5">
                            {claims.map((c, i) => (
                                <li key={i}>
                                    <strong>{c.category}</strong> in {c.field}: “{c.phrase}”
                                </li>
                            ))}
                        </ul>
                        <p className="mt-2 text-xs">
                            Income, lifestyle and health claims break FTC rules. Point to the Income Disclosure Statement instead.
                        </p>
                    </div>
                )}

                <div className="grid gap-6 xl:grid-cols-[minmax(0,520px)_minmax(0,1fr)]">
                    {/* Editor column */}
                    <div className="min-w-0 space-y-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <nav className="bg-muted inline-flex rounded-lg p-0.5" aria-label="Editor sections">
                                {(['blocks', 'settings'] as const).map((t) => (
                                    <button
                                        key={t}
                                        type="button"
                                        onClick={() => setTab(t)}
                                        aria-pressed={tab === t}
                                        className={cn(
                                            'rounded-md px-3 py-1.5 text-sm font-medium capitalize',
                                            tab === t ? 'bg-background shadow-sm' : 'text-muted-foreground',
                                        )}
                                    >
                                        {t}
                                    </button>
                                ))}
                            </nav>
                            <nav className="bg-muted ml-auto inline-flex items-center rounded-lg p-0.5" aria-label="Language">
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
                                        {l === 'es' && !content.es && <span className="text-muted-foreground ml-1 text-xs">(none)</span>}
                                    </button>
                                ))}
                            </nav>
                        </div>

                        {lang === 'es' && !content.es ? (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">No Spanish version yet</CardTitle>
                                    <CardDescription>Visitors reading in Spanish see the English page until you add one.</CardDescription>
                                </CardHeader>
                                <CardContent className="flex flex-wrap gap-2">
                                    <Button onClick={() => setContent((c) => ({ ...c, es: structuredClone(c.en) }))}>
                                        Copy the English page to translate
                                    </Button>
                                    <Button
                                        variant="outline"
                                        onClick={() => setContent((c) => ({ ...c, es: { ...emptyVersion(c.en.title), blocks: [] } }))}
                                    >
                                        Start empty
                                    </Button>
                                </CardContent>
                            </Card>
                        ) : tab === 'blocks' ? (
                            version && (
                                <BlockEditor
                                    blocks={version.blocks}
                                    onChange={(blocks) => setVersion({ ...version, blocks })}
                                    library={library}
                                    onUploaded={(m) => setLibrary((l) => [m, ...l])}
                                    allowed={allowed}
                                    focused={focused}
                                    onFocus={setFocused}
                                />
                            )
                        ) : (
                            version && (
                                <Card>
                                    <CardContent className="grid gap-5 pt-6">
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="title">Page title ({lang === 'en' ? 'English' : 'Español'})</Label>
                                            <Input
                                                id="title"
                                                value={version.title}
                                                maxLength={120}
                                                onChange={(e) => setVersion({ ...version, title: e.target.value })}
                                            />
                                            <p className="text-muted-foreground text-xs">Shown in menus and the browser tab.</p>
                                        </div>
                                        {page.kind !== 'home' && (
                                            <div className="grid gap-1.5">
                                                <Label htmlFor="slug">Web address</Label>
                                                <div className="flex items-center">
                                                    <span className="text-muted-foreground bg-muted rounded-l-md border border-r-0 px-2.5 py-2 text-sm">
                                                        charmnetworkglobal.com/
                                                    </span>
                                                    <Input
                                                        id="slug"
                                                        value={slug}
                                                        className="rounded-l-none"
                                                        onChange={(e) => setSlug(e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))}
                                                    />
                                                </div>
                                                <InputError message={slugProblem ?? errors.slug} />
                                                {page.published && slug !== page.slug && (
                                                    <p className="text-xs text-amber-700">Old links to /{page.slug} will stop working.</p>
                                                )}
                                            </div>
                                        )}
                                        {page.kind !== 'home' && (
                                            <div className="grid grid-cols-[1fr_120px] gap-3">
                                                <div className="grid gap-1.5">
                                                    <Label htmlFor="nav">Show in</Label>
                                                    <select
                                                        id="nav"
                                                        value={nav}
                                                        onChange={(e) => setNav(e.target.value as PageProps['nav'])}
                                                        className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                                                    >
                                                        <option value="header">Top menu</option>
                                                        <option value="footer">Footer</option>
                                                        <option value="none">Not in a menu (link only)</option>
                                                    </select>
                                                    {page.kind === 'legal' && (
                                                        <p className="text-muted-foreground text-xs">
                                                            Legal pages are always listed under Legal in the footer.
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="grid gap-1.5">
                                                    <Label htmlFor="order">Order</Label>
                                                    <Input
                                                        id="order"
                                                        type="number"
                                                        min={0}
                                                        max={999}
                                                        value={navOrder}
                                                        onChange={(e) => setNavOrder(Number(e.target.value))}
                                                    />
                                                </div>
                                            </div>
                                        )}
                                        <div className="grid gap-1.5">
                                            <div className="flex justify-between">
                                                <Label htmlFor="seo_title">Search engine title</Label>
                                                <span className="text-muted-foreground text-xs">{version.seo_title.length}/70</span>
                                            </div>
                                            <Input
                                                id="seo_title"
                                                value={version.seo_title}
                                                maxLength={70}
                                                placeholder={version.title}
                                                onChange={(e) => setVersion({ ...version, seo_title: e.target.value })}
                                            />
                                        </div>
                                        <div className="grid gap-1.5">
                                            <div className="flex justify-between">
                                                <Label htmlFor="seo_description">Search engine description</Label>
                                                <span className="text-muted-foreground text-xs">{version.seo_description.length}/170</span>
                                            </div>
                                            <textarea
                                                id="seo_description"
                                                rows={3}
                                                maxLength={170}
                                                value={version.seo_description}
                                                onChange={(e) => setVersion({ ...version, seo_description: e.target.value })}
                                                className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                                            />
                                            <p className="text-muted-foreground text-xs">Shown by Google and when the page is shared.</p>
                                        </div>
                                        {lang === 'es' && content.es && (
                                            <Button
                                                variant="outline"
                                                className="justify-self-start"
                                                onClick={() =>
                                                    window.confirm('Remove the Spanish version? Visitors will see English.') &&
                                                    setContent((c) => ({ ...c, es: null }))
                                                }
                                            >
                                                Remove the Spanish version
                                            </Button>
                                        )}

                                        <div className="space-y-2 border-t pt-5">
                                            <p className="text-sm font-medium">More actions</p>
                                            <div className="flex flex-wrap gap-2">
                                                {page.kind === 'legal' && page.needsReview && (
                                                    <Button
                                                        variant="outline"
                                                        onClick={() =>
                                                            post('reviewed', 'Confirm CNG’s counsel has reviewed and approved this text?', true)
                                                        }
                                                    >
                                                        Mark reviewed by counsel
                                                    </Button>
                                                )}
                                                {page.published && page.changes && (
                                                    <Button
                                                        variant="outline"
                                                        onClick={() =>
                                                            post('discard', 'Throw away the unpublished changes and go back to the live version?')
                                                        }
                                                    >
                                                        Discard unpublished changes
                                                    </Button>
                                                )}
                                                {page.published && page.kind !== 'home' && (
                                                    <Button
                                                        variant="outline"
                                                        onClick={() =>
                                                            post('unpublish', 'Take this page offline? Visitors will get "page not found".')
                                                        }
                                                    >
                                                        Take offline
                                                    </Button>
                                                )}
                                                {page.kind === 'page' && (
                                                    <Button
                                                        variant="destructive"
                                                        onClick={() =>
                                                            window.confirm('Delete this page for good?') &&
                                                            router.delete(route('admin.website.page.destroy', page.id))
                                                        }
                                                    >
                                                        Delete page
                                                    </Button>
                                                )}
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            )
                        )}
                    </div>

                    {/* Preview column */}
                    <div className="min-w-0">
                        <div className="sticky top-20 space-y-2">
                            <div className="flex items-center gap-2">
                                <p className="text-sm font-medium">Preview</p>
                                <span className="text-muted-foreground text-xs">
                                    {view === 'desktop' ? 'Live as you type' : 'Last saved draft, phone size'}
                                </span>
                                <nav className="bg-muted ml-auto inline-flex rounded-lg p-0.5" aria-label="Preview size">
                                    <button
                                        type="button"
                                        aria-pressed={view === 'desktop'}
                                        onClick={() => setView('desktop')}
                                        className={cn('rounded-md p-1.5', view === 'desktop' && 'bg-background shadow-sm')}
                                        title="Desktop"
                                    >
                                        <Monitor className="size-4" />
                                    </button>
                                    <button
                                        type="button"
                                        aria-pressed={view === 'phone'}
                                        onClick={() => setView('phone')}
                                        className={cn('rounded-md p-1.5', view === 'phone' && 'bg-background shadow-sm')}
                                        title="Phone"
                                    >
                                        <Smartphone className="size-4" />
                                    </button>
                                </nav>
                            </div>
                            <div className="cng-scroll bg-muted/40 h-[calc(100svh-10rem)] overflow-y-auto rounded-lg border">
                                {view === 'desktop' ? (
                                    <ScaledPreview scrollTo={focused}>
                                        {(version?.blocks ?? content.en.blocks).map((b) => (
                                            <div
                                                key={b.id}
                                                data-preview-block={b.id}
                                                className={cn(focused === b.id && 'outline-4 -outline-offset-4 outline-[#990000]/60')}
                                            >
                                                <BlockView block={b} ctx={preview} updated={page.publishedAt?.slice(0, 10)} />
                                            </div>
                                        ))}
                                    </ScaledPreview>
                                ) : (
                                    <div className="flex justify-center p-4">
                                        <iframe
                                            key={page.updated}
                                            title="Phone preview"
                                            src={route('admin.website.page.preview', page.id)}
                                            className="h-[760px] w-[390px] rounded-[2rem] border-8 border-[#231F20] bg-white shadow-xl"
                                        />
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
