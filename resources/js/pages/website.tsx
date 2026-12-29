import SiteRenderer from '@/components/cng/site/site-renderer';
import { ACCENTS, type SectionType, type SiteBanner, type SiteContent, type SiteProps, type SiteSection } from '@/components/cng/site/types';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { HttpError, putJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { closestCenter, DndContext, type DragEndEvent, KeyboardSensor, PointerSensor, useSensor, useSensors } from '@dnd-kit/core';
import { SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    Check,
    ChevronDown,
    Copy,
    ExternalLink,
    Eye,
    EyeOff,
    GripVertical,
    ImagePlus,
    LoaderCircle,
    Mail,
    Monitor,
    Phone,
    PowerOff,
    Rocket,
    Smartphone,
    Trash2,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

interface Flag {
    field: string;
    category: string;
    phrase: string;
    label: string;
    explain: string;
}

interface SiteState {
    status: 'draft' | 'in_review' | 'published' | 'changes_requested' | 'unpublished';
    draft: SiteContent;
    photo: string | null;
    flags: Flag[];
    isLive: boolean;
    hasChanges: boolean;
    approvedOnce: boolean;
    reviewNote: string | null;
    publishedAt: string | null;
    savedAt: string | null;
    reviewFirst: boolean;
    heldByStaff: boolean;
    customTexts: string[];
}

interface Question {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    message: string;
    consent_email: number | boolean;
    consent_sms: number | boolean;
    status: 'new' | 'contacted' | 'closed';
    at: string;
}

interface Props {
    tab: 'builder' | 'questions' | 'results';
    link: string;
    canPublish: boolean;
    academyGate: { slug: string; title: string } | null;
    site: SiteState | null;
    preview: SiteProps | null;
    library: {
        templates: string[];
        accents: string[];
        fonts: string[];
        faq: Record<string, string>;
        ctas: string[];
        layouts: Partial<Record<SectionType, string[]>>;
        banners: SiteBanner[];
        messages: Record<string, string[]>;
    };
    questions: Question[];
    newQuestions: number;
    results: { visits: number; joins: number; active: number; questions: number; weekly: { week: string; visits: number; joins: number }[] } | null;
}

const SECTION_NAMES: Record<SectionType, string> = {
    hero: 'Top of page',
    story: 'My story',
    books: 'Books Package',
    clothing: 'Clothing collection',
    how: 'How it works',
    faq: 'Questions & answers',
    video: 'Video',
    social: 'Social links',
    contact: 'Ask me a question',
    join: 'Join my team',
    banner: 'Banner or message',
};

/** Sprint 25g · names of the section layouts a member can pick. */
const LAYOUT_NAMES: Record<string, string> = {
    auto: 'As the design',
    'photo-right': 'Photo on the right',
    'photo-left': 'Photo on the left',
    centered: 'Centered',
    left: 'Left aligned',
    'image-left': 'Picture on the left',
    'image-right': 'Picture on the right',
    stacked: 'Picture above',
    grid: 'Cards side by side',
    list: 'One under another',
};

const TEMPLATES: Record<string, { name: string; text: string }> = {
    modern: { name: 'Modern', text: 'Clean and bright, your photo beside your headline.' },
    classic: { name: 'Classic', text: 'Warm and elegant, centered, with a round photo.' },
    bold: { name: 'Bold', text: 'Dark and striking, big type for a confident look.' },
    minimal: { name: 'Minimal', text: 'Quiet and simple: lots of white space, products first.' },
    elegant: { name: 'Elegant', text: 'Cream and gold, an arched photo, and fine lines.' },
    fresh: { name: 'Fresh', text: 'Light and friendly, a round photo on the left.' },
    boutique: { name: 'Boutique', text: 'Fashion style: a large photo and the clothing first.' },
    spotlight: { name: 'Spotlight', text: 'A bold color band with you in the center.' },
};

/** Choosing a design also applies its color and heading style; both can be changed afterwards. */
const TEMPLATE_THEME: Record<string, SiteContent['theme']> = {
    modern: { accent: 'crimson', font: 'sans' },
    classic: { accent: 'noir', font: 'serif' },
    bold: { accent: 'crimson', font: 'sans' },
    minimal: { accent: 'slate', font: 'sans' },
    elegant: { accent: 'gold', font: 'serif' },
    fresh: { accent: 'teal', font: 'sans' },
    boutique: { accent: 'rose', font: 'serif' },
    spotlight: { accent: 'indigo', font: 'sans' },
};

const STATUS: Record<SiteState['status'], { label: string; className: string }> = {
    draft: { label: 'Not published yet', className: 'bg-slate-600' },
    in_review: { label: 'Waiting for review', className: 'bg-amber-600' },
    published: { label: 'Live', className: 'bg-emerald-700' },
    changes_requested: { label: 'Changes requested', className: 'bg-red-700' },
    unpublished: { label: 'Offline', className: 'bg-red-700' },
};

/** D17 · My website. */
export default function Website(props: Props) {
    const { newQuestions, tab } = props;

    return (
        <AppLayout breadcrumbs={[{ title: __('My website'), href: '/website' }]}>
            <Head title={__('My website')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{__('My website')}</h1>
                    <nav aria-label={__('Website sections')} className="ml-auto flex gap-1 rounded-lg border p-1">
                        {(
                            [
                                ['builder', __('Builder')],
                                ['questions', newQuestions > 0 ? `${__('Questions')} (${newQuestions})` : __('Questions')],
                                ['results', __('Results')],
                            ] as const
                        ).map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/website?tab=${key}`}
                                aria-current={tab === key ? 'page' : undefined}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm',
                                    tab === key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted',
                                )}
                            >
                                {label}
                            </Link>
                        ))}
                    </nav>
                </div>
                {tab === 'questions' && <Questions questions={props.questions} />}
                {tab === 'results' && props.results && <Results results={props.results} link={props.link} />}
                {tab === 'builder' && (props.site && props.preview ? <Builder {...props} site={props.site} preview={props.preview} /> : <Start />)}
            </div>
        </AppLayout>
    );
}

function Start() {
    const [template, setTemplate] = useState('modern');
    const [language, setLanguage] = useState('en');

    return (
        <Card>
            <CardHeader>
                <CardTitle>{__('Create your website in two minutes')}</CardTitle>
                <CardDescription>
                    {__('Pick a design. We fill it in for you with your name and approved wording; change anything you like, then publish.')}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-6">
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {Object.entries(TEMPLATES).map(([key, t]) => (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={template === key}
                            onClick={() => setTemplate(key)}
                            className={cn(
                                'overflow-hidden rounded-xl border-2 text-left transition',
                                template === key ? 'border-primary ring-primary/20 ring-4' : 'hover:border-primary/40',
                            )}
                        >
                            <TemplateThumb template={key} />
                            <span className="block p-3">
                                <span className="font-semibold">{__(t.name)}</span>
                                <span className="text-muted-foreground block text-sm">{__(t.text)}</span>
                            </span>
                        </button>
                    ))}
                </div>
                <div className="flex flex-wrap items-end gap-3">
                    <label className="grid gap-1 text-sm font-medium">
                        {__('Website language')}
                        <select className="rounded-md border px-3 py-2" value={language} onChange={(e) => setLanguage(e.target.value)}>
                            <option value="en">English</option>
                            <option value="es">Español</option>
                        </select>
                    </label>
                    <Button size="lg" onClick={() => router.post('/website/start', { template, language })}>
                        {__('Start building')}
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}

/** A small drawing of each design, so people can choose without reading. */
function TemplateThumb({ template }: { template: string }) {
    if (template === 'elegant') {
        return (
            <span className="block bg-[#FBF7EF] p-4 text-center">
                <span className="mx-auto block h-10 w-8 rounded-t-full border border-[#8A6A12]/50 bg-[#F8F1DE]" />
                <span className="mx-auto mt-2 block h-2.5 w-3/4 rounded bg-[#231F20]/80" />
                <span className="mx-auto mt-1.5 block h-px w-8 bg-[#8A6A12]" />
                <span className="mx-auto mt-2 block h-3.5 w-14 rounded-full border border-[#8A6A12]" />
            </span>
        );
    }
    if (template === 'fresh') {
        return (
            <span className="block bg-[radial-gradient(circle_at_20%_20%,#E6F4F2,white_70%)] p-4">
                <span className="flex items-center gap-3">
                    <span className="size-14 shrink-0 rounded-full bg-white shadow ring-4 ring-white" />
                    <span className="grid flex-1 gap-1.5">
                        <span className="h-2.5 w-4/5 rounded bg-slate-800" />
                        <span className="h-1.5 w-full rounded bg-slate-300" />
                        <span className="mt-1 h-4 w-14 rounded-full bg-[#0F766E]" />
                    </span>
                </span>
            </span>
        );
    }
    if (template === 'boutique') {
        return (
            <span className="flex bg-[#FCEAF2]">
                <span className="h-20 w-2/5 bg-[#e9c7d6]" />
                <span className="grid flex-1 content-center gap-1.5 p-3">
                    <span className="h-1 w-10 rounded bg-[#BE185D]" />
                    <span className="h-2.5 w-4/5 rounded bg-slate-800" />
                    <span className="h-1.5 w-full rounded bg-slate-400" />
                    <span className="mt-1 h-3.5 w-12 rounded-full bg-[#231F20]" />
                </span>
            </span>
        );
    }
    if (template === 'spotlight') {
        return (
            <span className="block bg-[linear-gradient(135deg,#4338CA,#111827)] p-4 text-center">
                <span className="mx-auto block size-10 rounded-full bg-white/80 ring-4 ring-white/20" />
                <span className="mx-auto mt-2 block h-3 w-4/5 rounded bg-white" />
                <span className="mx-auto mt-1.5 block h-1.5 w-1/2 rounded bg-white/50" />
                <span className="mx-auto mt-2 block h-3.5 w-14 rounded-full bg-white" />
            </span>
        );
    }
    if (template === 'minimal') {
        return (
            <span className="block bg-white p-4">
                <span className="flex items-center gap-3">
                    <span className="size-9 shrink-0 rounded-full bg-slate-200" />
                    <span className="grid flex-1 gap-1.5">
                        <span className="h-2.5 w-3/4 rounded bg-slate-800" />
                        <span className="h-1.5 w-full rounded bg-slate-300" />
                    </span>
                </span>
                <span className="mt-3 block h-px w-full bg-slate-200" />
                <span className="mt-2 block h-3.5 w-14 rounded-full border border-slate-700" />
            </span>
        );
    }
    if (template === 'bold') {
        return (
            <span className="block bg-[#111214] p-4">
                <span className="flex items-center gap-3">
                    <span className="grid flex-1 gap-1.5">
                        <span className="h-3 w-4/5 rounded bg-white" />
                        <span className="h-3 w-3/5 rounded bg-white" />
                        <span className="mt-1 h-1.5 w-full rounded bg-white/40" />
                        <span className="mt-2 h-4 w-16 rounded-full bg-[#990000]" />
                    </span>
                    <span className="size-16 rounded-lg ring-2 ring-[#990000]" style={{ background: '#2a2c31' }} />
                </span>
            </span>
        );
    }
    if (template === 'classic') {
        return (
            <span className="block bg-[#FBF8F3] p-4 text-center">
                <span className="mx-auto block size-10 rounded-full bg-[#EFEDEE] ring-2 ring-white" />
                <span className="mx-auto mt-2 block h-2.5 w-3/4 rounded bg-[#231F20]/80" />
                <span className="mx-auto mt-1.5 block h-1.5 w-1/2 rounded bg-slate-300" />
                <span className="mx-auto mt-2 block h-4 w-16 rounded-full bg-[#231F20]" />
            </span>
        );
    }

    return (
        <span className="block bg-[#F7ECEC] p-4">
            <span className="flex items-center gap-3">
                <span className="grid flex-1 gap-1.5">
                    <span className="h-2.5 w-4/5 rounded bg-slate-800" />
                    <span className="h-1.5 w-full rounded bg-slate-400" />
                    <span className="h-1.5 w-3/4 rounded bg-slate-400" />
                    <span className="mt-1 h-4 w-16 rounded-full bg-[#990000]" />
                </span>
                <span className="size-16 rounded-2xl bg-white shadow" />
            </span>
        </span>
    );
}

function Builder({ site, preview, library, link, canPublish, academyGate }: Props & { site: SiteState; preview: SiteProps }) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [draft, setDraft] = useState<SiteContent>(site.draft);
    const [server, setServer] = useState<SiteState>(site);
    const [saving, setSaving] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
    const [saveError, setSaveError] = useState<string | null>(null);
    const [device, setDevice] = useState<'desktop' | 'phone'>('desktop');
    const [open, setOpen] = useState<string | null>('hero');
    const [copied, setCopied] = useState(false);
    const first = useRef(true);

    useEffect(() => setServer(site), [site]);

    // Save a moment after the member stops typing.
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        setSaving('saving');
        const timer = window.setTimeout(() => {
            putJson<{ site: SiteState }>('/website/draft', { draft })
                .then((r) => {
                    setServer(r.site);
                    setSaving('saved');
                    setSaveError(null);
                })
                .catch((e: unknown) => {
                    setSaving('error');
                    setSaveError(e instanceof HttpError ? e.message : __('Could not save. Check your connection.'));
                });
        }, 700);

        return () => window.clearTimeout(timer);
    }, [draft]);

    // The preview shows what you type straight away; video and social links as the server cleaned them.
    const previewSite = useMemo<SiteContent>(
        () => ({
            ...draft,
            sections: draft.sections.map((s) =>
                s.type === 'video' || s.type === 'social'
                    ? { ...s, data: { ...(server.draft.sections.find((x) => x.type === s.type)?.data ?? s.data) } }
                    : s,
            ),
        }),
        [draft, server.draft],
    );

    const update = (patch: Partial<SiteContent>) => setDraft((d) => ({ ...d, ...patch }));
    const updateSection = (type: SectionType, patch: Partial<SiteSection>) =>
        setDraft((d) => ({
            ...d,
            sections: d.sections.map((s) => (s.type === type ? { ...s, ...patch, data: { ...s.data, ...(patch.data ?? {}) } } : s)),
        }));
    const move = (index: number, by: number) =>
        setDraft((d) => {
            const next = [...d.sections];
            const target = index + by;
            if (target < 1 || target >= next.length || index < 1) {
                return d; // the top of the page stays first
            }
            [next[index], next[target]] = [next[target], next[index]];
            return { ...d, sections: next };
        });

    // Sprint 24a · drag-and-drop ordering; the top section (photo and headline) always stays first.
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );
    const onDragEnd = (e: DragEndEvent) => {
        if (!e.over || e.active.id === e.over.id) return;
        setDraft((d) => {
            const from = d.sections.findIndex((x) => x.type === e.active.id);
            const to = Math.max(
                1,
                d.sections.findIndex((x) => x.type === e.over!.id),
            );
            if (from < 1) return d;
            const next = [...d.sections];
            const [moved] = next.splice(from, 1);
            next.splice(to, 0, moved);
            return { ...d, sections: next };
        });
    };

    const status = STATUS[server.status];
    const blocked = saving === 'saving' || saving === 'error';

    return (
        // Test observation 27 Dec: separate scrolling. On wide screens the editor scrolls in its own column and
        // the preview stays in view; on smaller screens the preview follows the editor.
        <div className="grid gap-4 xl:grid-cols-[400px_minmax(0,1fr)] xl:items-start">
            <div
                className="grid content-start gap-4 xl:sticky xl:top-4 xl:max-h-[calc(100vh-2rem)] xl:overflow-y-auto xl:overscroll-contain xl:pr-2"
                aria-label={__('Website editor')}
                role="region"
                tabIndex={-1}
            >
                <Card>
                    <CardContent className="grid gap-3 pt-6">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge className={status.className}>{__(status.label)}</Badge>
                            <span className="text-muted-foreground ml-auto flex items-center gap-1 text-xs" aria-live="polite">
                                {saving === 'saving' && (
                                    <>
                                        <LoaderCircle className="size-3 animate-spin" /> {__('Saving…')}
                                    </>
                                )}
                                {saving === 'saved' && (
                                    <>
                                        <Check className="size-3" /> {__('All changes saved')}
                                    </>
                                )}
                            </span>
                        </div>
                        {saveError && <p className="text-sm text-red-700">{saveError}</p>}
                        {flash.status && (
                            <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                        )}
                        {server.reviewNote && server.status !== 'published' && (
                            <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">
                                {__('Note from CNG:')} {server.reviewNote}
                            </p>
                        )}
                        {server.flags.length > 0 && (
                            <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950">
                                <p className="flex items-center gap-2 font-medium">
                                    <AlertTriangle className="size-4" aria-hidden /> {__('Change these words before you publish')}
                                </p>
                                <ul className="mt-1 list-disc pl-5">
                                    {server.flags.map((f, i) => (
                                        <li key={i}>{f.explain || `“${f.phrase}” · ${f.label}`}</li>
                                    ))}
                                </ul>
                                <p className="mt-1 text-xs">
                                    {__('Talk about the products and your story. Avoid promising income, results, or a lifestyle.')}
                                </p>
                            </div>
                        )}
                        {academyGate && (
                            <p className="rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-950">
                                {__('Before publishing, finish the “:course” course in the Academy.', { course: academyGate.title })}{' '}
                                <Link href={`/academy/${academyGate.slug}`} className="font-medium underline underline-offset-4">
                                    {__('Start the course')}
                                </Link>
                            </p>
                        )}
                        <InputError message={errors.publish} />
                        <div className="flex flex-wrap gap-2">
                            <Button
                                disabled={
                                    !canPublish ||
                                    academyGate !== null ||
                                    blocked ||
                                    server.flags.length > 0 ||
                                    (!server.hasChanges && server.status === 'published') ||
                                    server.status === 'in_review'
                                }
                                onClick={() => router.post('/website/publish', {}, { preserveScroll: true })}
                            >
                                <Rocket className="size-4" /> {server.status === 'published' ? __('Publish changes') : __('Publish')}
                            </Button>
                            <Button variant="outline" asChild>
                                <a href="/website/preview" target="_blank" rel="noreferrer">
                                    <ExternalLink className="size-4" /> {__('Full preview')}
                                </a>
                            </Button>
                        </div>
                        {server.status === 'in_review' && server.customTexts.length > 0 && (
                            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                {__('CNG is reviewing the wording you wrote yourself. Your website goes live once it is approved.')}
                            </p>
                        )}
                        {server.reviewFirst || server.heldByStaff ? (
                            <p className="text-muted-foreground text-xs">
                                {__('CNG checks this website before it goes live, usually within one business day.')}
                            </p>
                        ) : (
                            <p className="text-muted-foreground text-xs">
                                {__('Publishing is instant. The legal footer and Income Disclosure link are added to every page for you.')}
                            </p>
                        )}
                        {server.isLive && (
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-muted-foreground w-fit"
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            __(
                                                'Take your website offline? Your link will show the Charm Network Global page until you publish again.',
                                            ),
                                        )
                                    )
                                        router.post('/website/offline', {}, { preserveScroll: true });
                                }}
                            >
                                <PowerOff className="size-4" /> {__('Take my website offline')}
                            </Button>
                        )}
                        {server.isLive && (
                            <div className="flex items-center gap-2 text-sm">
                                <a href={link} target="_blank" rel="noreferrer" className="truncate underline underline-offset-4">
                                    {link}
                                </a>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => {
                                        void navigator.clipboard?.writeText(link);
                                        setCopied(true);
                                    }}
                                >
                                    {copied ? <Check className="size-4" /> : <Copy className="size-4" />}{' '}
                                    <span className="sr-only">{__('Copy link')}</span>
                                </Button>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Panel title={__('Design')} id="design" open={open} setOpen={setOpen}>
                    <div className="grid gap-2">
                        {library.templates.map((t) => (
                            <button
                                key={t}
                                type="button"
                                aria-pressed={draft.template === t}
                                onClick={() => update({ template: t as SiteContent['template'], theme: TEMPLATE_THEME[t] ?? draft.theme })}
                                className={cn(
                                    'flex items-center gap-3 rounded-lg border-2 p-2 text-left',
                                    draft.template === t ? 'border-primary' : 'hover:border-primary/40',
                                )}
                            >
                                <span className="w-24 shrink-0 overflow-hidden rounded">
                                    <TemplateThumb template={t} />
                                </span>
                                <span className="text-sm">
                                    <span className="font-semibold">{__(TEMPLATES[t].name)}</span>
                                    <span className="text-muted-foreground block text-xs">{__(TEMPLATES[t].text)}</span>
                                </span>
                            </button>
                        ))}
                    </div>
                    <fieldset>
                        <legend className="mb-2 text-sm font-medium">{__('Color')}</legend>
                        <div className="flex flex-wrap gap-2">
                            {library.accents.map((a) => (
                                <button
                                    key={a}
                                    type="button"
                                    title={__(ACCENTS[a].name)}
                                    aria-label={__(ACCENTS[a].name)}
                                    aria-pressed={draft.theme.accent === a}
                                    onClick={() => update({ theme: { ...draft.theme, accent: a } })}
                                    className={cn('size-9 rounded-full ring-offset-2', draft.theme.accent === a && 'ring-2 ring-slate-900')}
                                    style={{ background: ACCENTS[a].hex }}
                                />
                            ))}
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend className="mb-2 text-sm font-medium">{__('Headings')}</legend>
                        <div className="flex gap-2">
                            {(
                                [
                                    ['sans', __('Modern'), 'font-sans'],
                                    ['serif', __('Elegant'), 'font-serif'],
                                ] as const
                            ).map(([f, label, cls]) => (
                                <button
                                    key={f}
                                    type="button"
                                    aria-pressed={draft.theme.font === f}
                                    onClick={() => update({ theme: { ...draft.theme, font: f } })}
                                    className={cn(
                                        'flex-1 rounded-lg border-2 px-3 py-2 text-lg',
                                        cls,
                                        draft.theme.font === f ? 'border-primary' : '',
                                    )}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                    </fieldset>
                    <label className="grid gap-1 text-sm font-medium">
                        {__('Website language')}
                        <select
                            className="rounded-md border px-3 py-2"
                            value={draft.language}
                            onChange={(e) => update({ language: e.target.value as SiteContent['language'] })}
                        >
                            <option value="en">English</option>
                            <option value="es">Español</option>
                        </select>
                    </label>
                </Panel>

                <Panel title={__('Your photo')} id="photo" open={open} setOpen={setOpen}>
                    <div className="flex items-center gap-4">
                        {server.photo ? (
                            <img src={server.photo} alt="" className="size-20 rounded-full object-cover" />
                        ) : (
                            <span className="bg-muted text-muted-foreground flex size-20 items-center justify-center rounded-full">
                                <ImagePlus className="size-6" aria-hidden />
                            </span>
                        )}
                        <div className="grid gap-2">
                            <label className="bg-primary text-primary-foreground inline-flex w-fit cursor-pointer items-center gap-2 rounded-md px-3 py-2 text-sm font-medium">
                                <ImagePlus className="size-4" aria-hidden /> {server.photo ? __('Change photo') : __('Upload a photo')}
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    className="sr-only"
                                    onChange={(e) => {
                                        const file = e.target.files?.[0];
                                        if (file) {
                                            router.post('/website/photo', { photo: file }, { forceFormData: true, preserveScroll: true });
                                        }
                                    }}
                                />
                            </label>
                            {server.photo && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="w-fit"
                                    onClick={() => router.delete('/website/photo', { preserveScroll: true })}
                                >
                                    <Trash2 className="size-4" /> {__('Remove')}
                                </Button>
                            )}
                        </div>
                    </div>
                    <InputError message={errors.photo} />
                    <p className="text-muted-foreground text-xs">
                        {__('A friendly, well-lit photo of you works best. We crop it square and remove hidden details such as location.')}
                    </p>
                </Panel>

                <Panel title={__('Sections')} id="sections" open={open} setOpen={setOpen} always>
                    <p className="text-muted-foreground text-xs">{__('Drag a section by its handle to move it, or use the arrows.')}</p>
                    <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
                        <SortableContext items={draft.sections.map((s) => s.type)} strategy={verticalListSortingStrategy}>
                            <ol className="grid gap-2">
                                {draft.sections.map((s, i) => (
                                    <SortableSection
                                        key={s.type}
                                        section={s}
                                        index={i}
                                        count={draft.sections.length}
                                        open={open === s.type}
                                        onToggle={() => setOpen(open === s.type ? null : s.type)}
                                        onMove={(by) => move(i, by)}
                                        onShow={() => updateSection(s.type, { enabled: !s.enabled })}
                                    >
                                        <SectionFields section={s} library={library} onChange={(data) => updateSection(s.type, { data })} />
                                        {library.layouts[s.type] && (
                                            <label className="grid gap-1 text-sm font-medium">
                                                {__('Layout')}
                                                <select
                                                    className="rounded-md border px-3 py-2"
                                                    value={s.layout ?? 'auto'}
                                                    onChange={(e) => updateSection(s.type, { layout: e.target.value })}
                                                >
                                                    {(library.layouts[s.type] ?? []).map((l) => (
                                                        <option key={l} value={l}>
                                                            {__(LAYOUT_NAMES[l] ?? l)}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                        )}
                                    </SortableSection>
                                ))}
                            </ol>
                        </SortableContext>
                    </DndContext>
                </Panel>

                <Panel title={__('Search & sharing')} id="seo" open={open} setOpen={setOpen}>
                    <MessageField
                        slot="description"
                        messages={library.messages}
                        label={__('Short description')}
                        hint={__('Shown in search results and when your link is shared.')}
                        value={draft.description}
                        max={160}
                        onChange={(v) => update({ description: v })}
                    />
                </Panel>
            </div>

            <div className="grid content-start gap-2 xl:sticky xl:top-4 xl:self-start">
                <div className="flex items-center gap-2">
                    <span className="text-muted-foreground text-sm">{__('Live preview')}</span>
                    <div className="ml-auto flex gap-1 rounded-lg border p-1">
                        <Button
                            size="sm"
                            variant={device === 'desktop' ? 'default' : 'ghost'}
                            onClick={() => setDevice('desktop')}
                            aria-pressed={device === 'desktop'}
                        >
                            <Monitor className="size-4" /> {__('Computer')}
                        </Button>
                        <Button
                            size="sm"
                            variant={device === 'phone' ? 'default' : 'ghost'}
                            onClick={() => setDevice('phone')}
                            aria-pressed={device === 'phone'}
                        >
                            <Smartphone className="size-4" /> {__('Phone')}
                        </Button>
                    </div>
                </div>
                <div className="bg-muted/50 flex justify-center rounded-xl border p-3">
                    <div
                        className={cn(
                            'h-[calc(100vh-11rem)] min-h-[560px] overflow-y-auto bg-white shadow-sm',
                            device === 'phone' ? 'w-[390px] rounded-[2rem] border-8 border-slate-900' : 'w-full rounded-lg border',
                        )}
                    >
                        <SiteRenderer {...preview} site={previewSite} member={{ ...preview.member, photo: server.photo }} />
                    </div>
                </div>
            </div>
        </div>
    );
}

function Panel({
    title,
    id,
    open,
    setOpen,
    always,
    children,
}: {
    title: string;
    id: string;
    open: string | null;
    setOpen: (v: string | null) => void;
    always?: boolean;
    children: React.ReactNode;
}) {
    const isOpen = always || open === id;

    return (
        <Card>
            <CardHeader className="py-4">
                {always ? (
                    <CardTitle className="text-base">{title}</CardTitle>
                ) : (
                    <button
                        type="button"
                        className="flex items-center gap-2 text-left"
                        aria-expanded={isOpen}
                        onClick={() => setOpen(isOpen ? null : id)}
                    >
                        <ChevronDown className={cn('size-4 transition', isOpen && 'rotate-180')} aria-hidden />
                        <CardTitle className="text-base">{title}</CardTitle>
                    </button>
                )}
            </CardHeader>
            {isOpen && <CardContent className="grid gap-4">{children}</CardContent>}
        </Card>
    );
}

function TextField({
    label,
    value,
    max,
    onChange,
    multiline,
    hint,
    placeholder,
}: {
    label: string;
    value: string;
    max: number;
    onChange: (v: string) => void;
    multiline?: boolean;
    hint?: string;
    placeholder?: string;
}) {
    const cls = 'w-full rounded-md border px-3 py-2 text-sm';

    return (
        <label className="grid gap-1 text-sm font-medium">
            <span className="flex">
                {label}
                <span className={cn('ml-auto text-xs font-normal', value.length > max * 0.9 ? 'text-amber-700' : 'text-muted-foreground')}>
                    {value.length}/{max}
                </span>
            </span>
            {multiline ? (
                <textarea
                    className={cls}
                    rows={5}
                    maxLength={max}
                    value={value}
                    placeholder={placeholder}
                    onChange={(e) => onChange(e.target.value)}
                />
            ) : (
                <Input maxLength={max} value={value} placeholder={placeholder} onChange={(e) => onChange(e.target.value)} />
            )}
            {hint && <span className="text-muted-foreground text-xs font-normal">{hint}</span>}
        </label>
    );
}

/** Sprint 29b · Choose CNG-approved wording, or write your own (reviewed by CNG before it goes live). */
function MessageField({
    slot,
    messages,
    label,
    value,
    max,
    multiline,
    hint,
    onChange,
}: {
    slot: string;
    messages: Record<string, string[]>;
    label: string;
    value: string;
    max: number;
    multiline?: boolean;
    hint?: string;
    onChange: (v: string) => void;
}) {
    const options = messages[slot] ?? [];
    const approved = options.includes(value);
    const [own, setOwn] = useState(!approved && value !== '');
    const selected = own ? '__own' : approved ? value : '';

    return (
        <div className="grid gap-1">
            <label className="grid gap-1 text-sm font-medium">
                {label}
                <select
                    className="rounded-md border px-3 py-2 text-sm font-normal"
                    value={selected}
                    onChange={(e) => {
                        if (e.target.value === '__own') {
                            setOwn(true);
                            return;
                        }
                        setOwn(false);
                        onChange(e.target.value);
                    }}
                >
                    <option value="" disabled>
                        {__('Choose approved wording…')}
                    </option>
                    {options.map((o) => (
                        <option key={o} value={o}>
                            {o.length > 110 ? `${o.slice(0, 107)}…` : o}
                        </option>
                    ))}
                    <option value="__own">{__('Write my own (CNG reviews it before it goes live)')}</option>
                </select>
            </label>
            {own ? (
                <>
                    <TextField label={__('Your own wording')} value={value} max={max} onChange={onChange} multiline={multiline} hint={hint} />
                    <p className="text-xs text-amber-800">{__('Your own wording is checked by CNG before your website goes live.')}</p>
                </>
            ) : (
                approved && value.length > 110 && <p className="text-muted-foreground text-xs">{value}</p>
            )}
        </div>
    );
}

function SectionFields({
    section,
    library,
    onChange,
}: {
    section: SiteSection;
    library: Props['library'];
    onChange: (data: SiteSection['data']) => void;
}) {
    const d = section.data;
    const set = (key: string) => (v: string) => onChange({ ...d, [key]: v });
    // Sprint 29b · visible wording is chosen from CNG's approved messages; own wording is reviewed first.
    const msg = (field: string, label: string, max: number, multiline?: boolean, hint?: string) => (
        <MessageField
            slot={`${section.type}.${field}`}
            messages={library.messages}
            label={label}
            value={String(d[field as keyof typeof d] ?? '')}
            max={max}
            multiline={multiline}
            hint={hint}
            onChange={set(field)}
        />
    );
    const title =
        section.type === 'video' ? (
            <TextField label={__('Title')} value={d.title ?? ''} max={60} onChange={set('title')} />
        ) : (
            msg('title', __('Title'), 60)
        );

    switch (section.type) {
        case 'hero':
            return (
                <>
                    {msg('headline', __('Headline'), 80)}
                    {msg('subheadline', __('Introduction'), 240, true)}
                    <label className="grid gap-1 text-sm font-medium">
                        {__('Main button')}
                        <select className="rounded-md border px-3 py-2" value={d.cta} onChange={(e) => set('cta')(e.target.value)}>
                            <option value="books">{__('Get the Books Package')}</option>
                            <option value="shop">{__('Shop the clothing collection')}</option>
                            <option value="join">{__('Join my team')}</option>
                            <option value="contact">{__('Ask me a question')}</option>
                        </select>
                    </label>
                </>
            );
        case 'story':
            return (
                <>
                    {title}
                    {msg(
                        'body',
                        __('Your story'),
                        1500,
                        true,
                        __('Why you joined and what you enjoy about the books and clothing. Keep it personal and honest.'),
                    )}
                </>
            );
        case 'books':
        case 'clothing':
            return (
                <>
                    {title}
                    {msg('note', __('Short note'), 240, true)}
                    {section.type === 'books' && (
                        <p className="text-muted-foreground text-xs">{__('The price is shown automatically and always stays up to date.')}</p>
                    )}
                </>
            );
        case 'how':
            return (
                <>
                    {title}
                    <p className="text-muted-foreground text-xs">{__('The four steps are written by CNG so they are always accurate.')}</p>
                </>
            );
        case 'faq':
            return (
                <>
                    {title}
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">{__('Questions to show (answers approved by CNG)')}</legend>
                        {Object.entries(library.faq).map(([key, q]) => (
                            <label key={key} className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={(d.items ?? []).includes(key)}
                                    onChange={(e) =>
                                        onChange(
                                            withItems(d, e.target.checked ? [...(d.items ?? []), key] : (d.items ?? []).filter((k) => k !== key)),
                                        )
                                    }
                                />
                                {q}
                            </label>
                        ))}
                    </fieldset>
                </>
            );
        case 'video':
            return (
                <>
                    {title}
                    <TextField
                        label={__('YouTube or Vimeo link')}
                        value={d.url ?? ''}
                        max={200}
                        onChange={set('url')}
                        placeholder="https://www.youtube.com/watch?v=…"
                    />
                </>
            );
        case 'social':
            return (
                <>
                    <TextField label="Instagram" value={d.instagram ?? ''} max={120} onChange={set('instagram')} placeholder="@yourname" />
                    <TextField label="Facebook" value={d.facebook ?? ''} max={120} onChange={set('facebook')} placeholder="yourname" />
                    <TextField label="TikTok" value={d.tiktok ?? ''} max={120} onChange={set('tiktok')} placeholder="@yourname" />
                    <TextField label="YouTube" value={d.youtube ?? ''} max={120} onChange={set('youtube')} placeholder="@yourname" />
                    <TextField
                        label={__('WhatsApp number (with country code)')}
                        value={d.whatsapp ?? ''}
                        max={20}
                        onChange={set('whatsapp')}
                        placeholder="+1 555 123 4567"
                    />
                </>
            );
        case 'contact':
            return (
                <>
                    {title}
                    {msg('intro', __('Introduction'), 240, true)}
                    <p className="text-muted-foreground text-xs">
                        {__('Questions arrive under Questions and as an alert. The visitor gets a thank-you email.')}
                    </p>
                </>
            );
        case 'join':
            return (
                <>
                    {title}
                    {msg('text', __('Text'), 300, true)}
                </>
            );
        case 'banner':
            return (
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">{__('Choose a banner (written and approved by CNG)')}</legend>
                    {library.banners.length === 0 ? (
                        <p className="text-muted-foreground text-xs">{__('No banners are available right now.')}</p>
                    ) : (
                        library.banners.map((b) => (
                            <label
                                key={b.id}
                                className={cn(
                                    'flex cursor-pointer items-start gap-2 rounded-md border p-2 text-sm',
                                    d.banner === String(b.id) && 'border-[#990000] bg-[#990000]/5',
                                )}
                            >
                                <input
                                    type="radio"
                                    name="banner"
                                    className="mt-1"
                                    checked={d.banner === String(b.id)}
                                    onChange={() => set('banner')(String(b.id))}
                                />
                                <span>
                                    <span className="font-semibold">{b.title}</span>
                                    <span className="text-muted-foreground block text-xs">{b.text}</span>
                                </span>
                            </label>
                        ))
                    )}
                    <p className="text-muted-foreground text-xs">
                        {__(
                            'Drag the section to place the banner anywhere on your page. CNG may change or retire banners; a retired banner disappears from your page.',
                        )}
                    </p>
                </fieldset>
            );
    }
}

/** FAQ choices live beside the text fields of a section. */
function withItems(d: SiteSection['data'], items: string[]): SiteSection['data'] {
    return Object.assign({}, d, { items }) as SiteSection['data'];
}

function Questions({ questions }: { questions: Question[] }) {
    if (questions.length === 0) {
        return (
            <Card>
                <CardContent className="text-muted-foreground p-8 text-center text-sm">
                    {__('No questions yet. When visitors use “Ask me a question” on your website, they appear here.')}
                </CardContent>
            </Card>
        );
    }

    return (
        <div className="grid gap-3">
            {questions.map((q) => (
                <Card key={q.id} className={cn(q.status === 'new' && 'border-primary')}>
                    <CardContent className="grid gap-2 pt-6 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-semibold">{q.name}</span>
                            {q.status === 'new' && <Badge>{__('New')}</Badge>}
                            <span className="text-muted-foreground">{formatDateTime(q.at)}</span>
                            <select
                                aria-label={__('Status')}
                                className="ml-auto rounded-md border px-2 py-1 text-sm"
                                value={q.status}
                                onChange={(e) => router.put(`/website/questions/${q.id}`, { status: e.target.value }, { preserveScroll: true })}
                            >
                                <option value="new">{__('New')}</option>
                                <option value="contacted">{__('Replied')}</option>
                                <option value="closed">{__('Done')}</option>
                            </select>
                        </div>
                        <p className="whitespace-pre-line">{q.message}</p>
                        <div className="flex flex-wrap gap-3">
                            {q.email && (
                                <a href={`mailto:${q.email}`} className="inline-flex items-center gap-1 underline underline-offset-4">
                                    <Mail className="size-4" aria-hidden /> {q.email}
                                </a>
                            )}
                            {q.phone && (
                                <a href={`tel:${q.phone}`} className="inline-flex items-center gap-1 underline underline-offset-4">
                                    <Phone className="size-4" aria-hidden /> {q.phone}
                                </a>
                            )}
                        </div>
                        <p className="text-muted-foreground text-xs">
                            {q.consent_email ? __('May be emailed.') : __('Did not agree to emails.')}{' '}
                            {q.consent_sms ? __('May be texted.') : __('Did not agree to texts.')}
                        </p>
                    </CardContent>
                </Card>
            ))}
        </div>
    );
}

function Results({ results, link }: { results: NonNullable<Props['results']>; link: string }) {
    const max = Math.max(1, ...results.weekly.map((w) => w.visits));

    return (
        <div className="grid gap-4">
            <div className="grid gap-3 sm:grid-cols-4">
                {(
                    [
                        [__('Visits'), results.visits],
                        [__('Questions'), results.questions],
                        [__('Joined'), results.joins],
                        [__('Active in your team'), results.active],
                    ] as const
                ).map(([label, n]) => (
                    <Card key={label}>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs font-semibold uppercase">{label}</CardDescription>
                            <CardTitle className="text-3xl">{n}</CardTitle>
                        </CardHeader>
                    </Card>
                ))}
            </div>
            <p className="text-muted-foreground text-sm">{__('Last 30 days, for :link', { link })}</p>
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">{__('Visits per week')}</CardTitle>
                </CardHeader>
                <CardContent>
                    <div className="flex h-40 items-end gap-2">
                        {results.weekly.map((w) => (
                            <div key={w.week} className="flex flex-1 flex-col items-center gap-1">
                                <span className="text-xs tabular-nums">{w.visits}</span>
                                <div className="bg-primary w-full rounded-t" style={{ height: `${(w.visits / max) * 100}%`, minHeight: 2 }} />
                                <span className="text-muted-foreground text-[10px]">{w.week.slice(5)}</span>
                            </div>
                        ))}
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}

/** One section in the builder list: drag handle, arrows, show/hide, and its fields when open. */
function SortableSection({
    section: s,
    index: i,
    count,
    open,
    onToggle,
    onMove,
    onShow,
    children,
}: {
    section: SiteSection;
    index: number;
    count: number;
    open: boolean;
    onToggle: () => void;
    onMove: (by: number) => void;
    onShow: () => void;
    children: React.ReactNode;
}) {
    const fixed = s.type === 'hero';
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({
        id: s.type,
        disabled: fixed,
    });

    return (
        <li
            ref={setNodeRef}
            style={{ transform: CSS.Transform.toString(transform), transition }}
            className={cn('bg-card rounded-lg border', isDragging && 'relative z-10 shadow-lg ring-2 ring-[#990000]/40')}
        >
            <div className="flex items-center gap-1 p-2">
                {fixed ? (
                    <span className="size-8" aria-hidden />
                ) : (
                    <button
                        type="button"
                        ref={setActivatorNodeRef}
                        {...attributes}
                        {...listeners}
                        className="text-muted-foreground hover:text-foreground flex size-8 cursor-grab touch-none items-center justify-center rounded active:cursor-grabbing"
                        aria-label={__('Drag to move the :section section', { section: __(SECTION_NAMES[s.type]) })}
                    >
                        <GripVertical className="size-4" />
                    </button>
                )}
                <button
                    type="button"
                    className="flex flex-1 items-center gap-2 text-left text-sm font-medium"
                    aria-expanded={open}
                    onClick={onToggle}
                >
                    <ChevronDown className={cn('size-4 transition', open && 'rotate-180')} aria-hidden />
                    <span className={cn(!s.enabled && 'text-muted-foreground line-through')}>{__(SECTION_NAMES[s.type])}</span>
                </button>
                {!fixed && (
                    <>
                        <Button
                            size="icon"
                            variant="ghost"
                            className="size-8"
                            disabled={i <= 1}
                            onClick={() => onMove(-1)}
                            aria-label={__('Move up')}
                        >
                            <ArrowUp className="size-4" />
                        </Button>
                        <Button
                            size="icon"
                            variant="ghost"
                            className="size-8"
                            disabled={i === count - 1}
                            onClick={() => onMove(1)}
                            aria-label={__('Move down')}
                        >
                            <ArrowDown className="size-4" />
                        </Button>
                        <Button
                            size="icon"
                            variant="ghost"
                            className="size-8"
                            onClick={onShow}
                            aria-label={s.enabled ? __('Hide section') : __('Show section')}
                        >
                            {s.enabled ? <Eye className="size-4" /> : <EyeOff className="size-4" />}
                        </Button>
                    </>
                )}
            </div>
            {open && <div className="grid gap-3 border-t p-3">{children}</div>}
        </li>
    );
}
