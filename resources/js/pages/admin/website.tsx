import { uploadPicture } from '@/components/cng/cms/editor/media-picker';
import { type MediaItem } from '@/components/cng/cms/types';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Copy, ExternalLink, FileText, Home, Loader2, Newspaper, Plus, Scale, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';

interface PageRow {
    id: number;
    slug: string;
    kind: 'home' | 'page' | 'legal';
    title: string;
    url: string;
    published: boolean;
    changes: boolean;
    nav: 'none' | 'header' | 'footer';
    needsReview: boolean;
    spanish: boolean;
    updated: string;
}
interface PostRow {
    id: number;
    slug: string;
    title: string;
    category: string | null;
    author: string;
    published: boolean;
    changes: boolean;
    date: string | null;
    cover: string | null;
    updated: string;
}
interface Props {
    tab: 'pages' | 'blog' | 'media';
    pages: PageRow[];
    posts: PostRow[];
    media: MediaItem[];
}

const NAV = { header: 'Top menu', footer: 'Footer', none: 'Link only' } as const;

function Status({ published, changes }: { published: boolean; changes: boolean }) {
    if (!published) return <Badge variant="secondary">Draft</Badge>;
    if (changes) return <Badge className="bg-amber-100 text-amber-900 hover:bg-amber-100">Live · unpublished changes</Badge>;
    return <Badge className="bg-emerald-100 text-emerald-900 hover:bg-emerald-100">Live</Badge>;
}

/** A26 · Website builder home: pages, blog posts and the picture library. */
export default function Website({ tab, pages, posts, media }: Props) {
    const [creating, setCreating] = useState<null | 'page' | 'post'>(null);
    const groups: { title: string; icon: typeof Home; rows: PageRow[] }[] = [
        { title: 'Main pages', icon: FileText, rows: pages.filter((p) => p.kind !== 'legal') },
        { title: 'Legal pages', icon: Scale, rows: pages.filter((p) => p.kind === 'legal') },
    ];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Website & blog', href: '/admin/website' },
            ]}
        >
            <Head title="Website & blog" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Website & blog <span className="text-muted-foreground ml-1 align-middle text-sm font-normal">A26</span>
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            Build pages from blocks, write the blog, and manage pictures. Visitors only see what you publish.
                        </p>
                    </div>
                    <a
                        href="/"
                        target="_blank"
                        rel="noopener"
                        className="text-muted-foreground hover:text-foreground ml-auto inline-flex items-center gap-1 text-sm"
                    >
                        <ExternalLink className="size-4" /> Open the website
                    </a>
                </div>

                <nav className="bg-muted inline-flex w-fit rounded-lg p-0.5" aria-label="Website sections">
                    {(
                        [
                            ['pages', 'Pages', pages.length],
                            ['blog', 'Blog', posts.length],
                            ['media', 'Pictures', media.length],
                        ] as const
                    ).map(([key, label, count]) => (
                        <Link
                            key={key}
                            href={`/admin/website?tab=${key}`}
                            preserveScroll
                            aria-current={tab === key ? 'page' : undefined}
                            className={cn(
                                'rounded-md px-3.5 py-1.5 text-sm font-medium',
                                tab === key ? 'bg-background shadow-sm' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {label} <span className="text-muted-foreground ml-0.5 text-xs tabular-nums">{count}</span>
                        </Link>
                    ))}
                </nav>

                {tab === 'pages' && (
                    <>
                        <div>
                            <Button onClick={() => setCreating('page')}>
                                <Plus /> New page
                            </Button>
                        </div>
                        {groups.map(({ title, icon: Icon, rows }) => (
                            <section key={title} className="space-y-2">
                                <h2 className="text-muted-foreground flex items-center gap-2 text-xs font-semibold tracking-wide uppercase">
                                    <Icon className="size-4" /> {title}
                                </h2>
                                <Card className="py-0">
                                    <ul className="divide-y">
                                        {rows.map((p) => (
                                            <li key={p.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
                                                <div className="min-w-0 flex-1">
                                                    <Link href={route('admin.website.page', p.id)} className="font-medium hover:underline">
                                                        {p.kind === 'home' && (
                                                            <Home className="text-muted-foreground mr-1.5 inline size-4 align-[-2px]" />
                                                        )}
                                                        {p.title}
                                                    </Link>
                                                    <p className="text-muted-foreground truncate text-xs">{p.kind === 'home' ? '/' : `/${p.slug}`}</p>
                                                </div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Status published={p.published} changes={p.changes} />
                                                    {p.needsReview && (
                                                        <Badge className="bg-red-100 text-red-900 hover:bg-red-100">Counsel review</Badge>
                                                    )}
                                                    {p.kind !== 'home' && <Badge variant="outline">{NAV[p.nav]}</Badge>}
                                                    <Badge variant="outline" className={cn(!p.spanish && 'text-muted-foreground')}>
                                                        {p.spanish ? 'EN · ES' : 'EN only'}
                                                    </Badge>
                                                </div>
                                                <span className="text-muted-foreground w-full text-xs sm:w-auto">
                                                    Edited {formatDateTime(p.updated)}
                                                </span>
                                                <Button asChild size="sm" variant="outline">
                                                    <Link href={route('admin.website.page', p.id)}>Edit</Link>
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                </Card>
                            </section>
                        ))}
                    </>
                )}

                {tab === 'blog' && (
                    <>
                        <div className="flex flex-wrap items-center gap-3">
                            <Button onClick={() => setCreating('post')}>
                                <Plus /> New post
                            </Button>
                            <a
                                href="/blog"
                                target="_blank"
                                rel="noopener"
                                className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm"
                            >
                                <ExternalLink className="size-4" /> Open the blog
                            </a>
                        </div>
                        {posts.length === 0 ? (
                            <Card>
                                <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                                    <Newspaper className="text-muted-foreground size-10" />
                                    <p className="font-medium">No posts yet</p>
                                    <p className="text-muted-foreground max-w-sm text-sm">
                                        News, member stories and tips keep the website fresh and help people find CNG on Google.
                                    </p>
                                    <Button onClick={() => setCreating('post')}>
                                        <Plus /> Write the first post
                                    </Button>
                                </CardContent>
                            </Card>
                        ) : (
                            <Card className="py-0">
                                <ul className="divide-y">
                                    {posts.map((p) => (
                                        <li key={p.id} className="flex items-center gap-4 px-4 py-3">
                                            {p.cover ? (
                                                <img src={p.cover} alt="" className="size-14 shrink-0 rounded-md object-cover" />
                                            ) : (
                                                <div className="bg-muted size-14 shrink-0 rounded-md" />
                                            )}
                                            <div className="min-w-0 flex-1">
                                                <Link href={route('admin.website.post', p.id)} className="font-medium hover:underline">
                                                    {p.title}
                                                </Link>
                                                <p className="text-muted-foreground truncate text-xs">
                                                    {[p.category, p.author, p.date].filter(Boolean).join(' · ')}
                                                </p>
                                            </div>
                                            <Status published={p.published} changes={p.changes} />
                                            <Button asChild size="sm" variant="outline">
                                                <Link href={route('admin.website.post', p.id)}>Edit</Link>
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        )}
                    </>
                )}

                {tab === 'media' && <MediaLibrary media={media} />}
            </div>

            <CreateDialog kind={creating} onClose={() => setCreating(null)} />
        </AppLayout>
    );
}

function CreateDialog({ kind, onClose }: { kind: null | 'page' | 'post'; onClose: () => void }) {
    const form = useForm({ title: '' });
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(kind === 'post' ? route('admin.website.posts.store') : route('admin.website.pages.store'), { onSuccess: () => form.reset() });
    };
    return (
        <Dialog open={kind !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{kind === 'post' ? 'New blog post' : 'New page'}</DialogTitle>
                        <DialogDescription>
                            {kind === 'post'
                                ? 'Give it a title; you can change everything later.'
                                : 'Give it a title. Its web address is made from the title and can be changed later.'}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor="new-title">Title</Label>
                        <Input
                            id="new-title"
                            autoFocus
                            value={form.data.title}
                            maxLength={kind === 'post' ? 140 : 120}
                            onChange={(e) => form.setData('title', e.target.value)}
                        />
                        <InputError message={form.errors.title} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing || !form.data.title.trim()}>
                            {form.processing && <Loader2 className="animate-spin" />} Create
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function MediaLibrary({ media }: { media: MediaItem[] }) {
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);

    const upload = async (files: FileList | null) => {
        if (!files?.length) return;
        setBusy(true);
        let added = 0;
        for (const file of Array.from(files)) {
            try {
                await uploadPicture(file);
                added++;
            } catch (e) {
                toast.error(`${file.name}: ${(e as Error).message}`);
            }
        }
        setBusy(false);
        if (input.current) input.current.value = '';
        if (added) {
            toast.success(added === 1 ? 'Picture added.' : `${added} pictures added.`);
            router.reload({ only: ['media'] });
        }
    };

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-3">
                <input
                    ref={input}
                    type="file"
                    multiple
                    accept="image/jpeg,image/png,image/webp,image/gif"
                    className="hidden"
                    onChange={(e) => upload(e.target.files)}
                />
                <Button onClick={() => input.current?.click()} disabled={busy}>
                    {busy ? <Loader2 className="animate-spin" /> : <Upload />} Upload pictures
                </Button>
                <p className="text-muted-foreground text-sm">JPG, PNG, WebP, or GIF up to 15 MB. Hidden data such as location is removed.</p>
            </div>
            {media.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border border-dashed p-10 text-center text-sm">No pictures yet.</p>
            ) : (
                <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                    {media.map((m) => (
                        <MediaCard key={m.id} m={m} />
                    ))}
                </ul>
            )}
        </div>
    );
}

function MediaCard({ m }: { m: MediaItem }) {
    const [alt, setAlt] = useState(m.alt);
    return (
        <li className="bg-card overflow-hidden rounded-lg border">
            <img src={m.url} alt={m.alt} loading="lazy" className="aspect-square w-full object-cover" />
            <div className="space-y-2 p-2.5">
                <p className="truncate text-xs font-medium" title={m.name}>
                    {m.name}
                </p>
                <p className="text-muted-foreground text-[11px]">
                    {m.width}×{m.height} · {Math.round(m.size / 1024)} KB
                </p>
                <Input
                    value={alt}
                    placeholder="Describe the picture"
                    aria-label={`Description of ${m.name}`}
                    className="h-8 text-xs"
                    onChange={(e) => setAlt(e.target.value)}
                    onBlur={() =>
                        alt !== m.alt && alt.trim() && router.put(route('admin.website.media.update', m.id), { alt }, { preserveScroll: true })
                    }
                />
                <div className="flex gap-1">
                    <Button
                        size="sm"
                        variant="ghost"
                        className="h-7 px-2 text-xs"
                        onClick={() => navigator.clipboard.writeText(window.location.origin + m.url).then(() => toast.success('Address copied.'))}
                    >
                        <Copy className="size-3.5" /> Copy
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        className="ml-auto h-7 px-2 text-xs text-red-700 hover:bg-red-50 hover:text-red-800"
                        onClick={() =>
                            window.confirm('Delete this picture?') &&
                            router.delete(route('admin.website.media.destroy', m.id), { preserveScroll: true })
                        }
                    >
                        <Trash2 className="size-3.5" /> Delete
                    </Button>
                </div>
            </div>
        </li>
    );
}
