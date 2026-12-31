import { cn } from '@/lib/utils';
import { useForm, usePage } from '@inertiajs/react';
import { ArrowRight, BookOpen, Facebook, Instagram, MessageCircle, Music2, Shirt, UserRound, Youtube } from 'lucide-react';
import { type CSSProperties, type ReactNode } from 'react';
import { ACCENTS, type SiteProps, type SiteSection, siteWords, type SiteWords } from './types';

/**
 * A member's website. The same component draws the public page, the builder's live preview and the
 * staff review, so what the member sees is exactly what visitors get. Layout follows the width of
 * its container (container queries), so the builder's phone preview is a true phone layout.
 */
export default function SiteRenderer(props: SiteProps) {
    const { site, member } = props;
    const w = siteWords(site.language);
    const accent = ACCENTS[site.theme.accent] ?? ACCENTS.crimson;
    const style = { '--accent': accent.hex, '--accent-soft': accent.soft } as CSSProperties;
    const heading = site.theme.font === 'serif' ? 'font-serif' : 'font-sans';
    const dark = site.template === 'bold';
    const sections = site.sections.filter((s) => s.enabled);
    const ctx: Ctx = { ...props, w, heading, dark };

    return (
        <div
            style={style}
            lang={site.language}
            className={cn(
                'cng-site @container min-h-full font-sans text-[#231F20] antialiased',
                site.template === 'classic' ? 'bg-[#FBF8F3]' : site.template === 'elegant' ? 'bg-[#FBF7EF]' : 'bg-white',
            )}
        >
            <header className={cn('sticky top-0 z-10 border-b backdrop-blur', dark ? 'border-white/10 bg-[#1A1617]/90 text-white' : 'bg-white/90')}>
                <div className="mx-auto flex max-w-5xl items-center gap-3 px-4 py-3">
                    <img src="/brand/seal-96.png" alt="Charm Network Global" className="size-10 shrink-0 rounded-full" />
                    <div className="mr-auto min-w-0 leading-tight">
                        <p className={cn('truncate font-semibold', heading)}>{member.name}</p>
                        <p className={cn('truncate text-xs', dark ? 'text-white/60' : 'text-slate-500')}>
                            {w.distributor}
                            <span className="hidden @md:inline"> · Charm Network Global</span>
                        </p>
                    </div>
                    <A
                        ctx={ctx}
                        href={props.links.join}
                        className="shrink-0 rounded-full bg-[var(--accent)] px-4 py-2 text-sm font-semibold whitespace-nowrap text-white"
                    >
                        {w.joinNow}
                    </A>
                </div>
            </header>
            <main>
                {sections.map((s, i) => (
                    <Section key={s.id} section={s} index={i} ctx={ctx} />
                ))}
            </main>
            <footer className={cn('border-t px-4 py-8 text-sm', dark ? 'border-white/10 bg-[#1A1617] text-white/70' : 'bg-slate-50 text-slate-600')}>
                <div className="mx-auto grid max-w-5xl gap-3">
                    <p>
                        <A ctx={ctx} href={props.links.disclosure} className="font-medium underline underline-offset-4">
                            {w.disclosure}
                        </A>
                    </p>
                    <p className="text-xs">{w.footer.replace(':name', member.name)}</p>
                </div>
            </footer>
        </div>
    );
}

interface Ctx extends SiteProps {
    w: SiteWords;
    heading: string;
    dark: boolean;
}

/** Links: normal on the live site; open in a new tab from the builder and staff review. */
function A({ ctx, href, className, children }: { ctx: Ctx; href: string; className?: string; children: ReactNode }) {
    const external = ctx.mode !== 'live' || href.startsWith('http');

    return (
        <a href={href} className={className} {...(external ? { target: '_blank', rel: 'noreferrer' } : {})}>
            {children}
        </a>
    );
}

function Photo({ ctx, className }: { ctx: Ctx; className?: string }) {
    if (ctx.member.photo) {
        return <img src={ctx.member.photo} alt={ctx.member.name} className={cn('aspect-square object-cover', className)} />;
    }

    return (
        <div className={cn('flex aspect-square flex-col items-center justify-center gap-2 bg-[var(--accent-soft)] text-[var(--accent)]', className)}>
            <UserRound className="size-1/3" aria-hidden />
            {ctx.mode !== 'live' && <span className="text-xs font-medium">{ctx.w.noPhoto}</span>}
        </div>
    );
}

function Section({ section, index, ctx }: { section: SiteSection; index: number; ctx: Ctx }) {
    const d = section.data;
    const { w, heading, dark, site } = ctx;
    // Bands alternate; in the Bold design the dark bands fall on even positions so they never touch the dark top section.
    const alt = dark ? index % 2 === 0 : index % 2 === 1;
    const minimal = site.template === 'minimal';
    const centred = site.template === 'classic' || site.template === 'elegant';
    const band = cn(
        'px-4 py-14 @2xl:py-20',
        minimal
            ? 'border-t border-slate-100'
            : dark
              ? alt
                  ? 'bg-[#1A1617] text-white'
                  : 'bg-white'
              : centred
                ? alt
                    ? 'bg-white'
                    : ''
                : site.template === 'fresh'
                  ? alt
                      ? 'bg-[var(--accent-soft)]/60'
                      : ''
                  : site.template === 'boutique'
                    ? alt
                        ? 'bg-stone-50'
                        : ''
                    : alt
                      ? 'bg-slate-50'
                      : '',
    );
    const title = (text: string, center = centred) =>
        text && (
            <h2 className={cn('text-3xl font-bold tracking-tight @2xl:text-4xl', heading, center && 'text-center')}>
                {text}
                {site.template === 'elegant' && <span className="mx-auto mt-4 block h-px w-16 bg-[var(--accent)]" aria-hidden />}
            </h2>
        );
    const layout = section.layout && section.layout !== 'auto' ? section.layout : null;
    const cta = {
        books: [w.books, ctx.links.books],
        shop: [w.shop, ctx.links.shop],
        join: [w.join, ctx.links.join],
        contact: [w.contact, '#contact'],
    } as const;

    switch (section.type) {
        case 'hero': {
            const [label, href] = cta[(d.cta as keyof typeof cta) ?? 'books'] ?? cta.books;
            const button = (cls: string) => (
                <A ctx={ctx} href={href} className={cn('inline-flex items-center gap-2 rounded-full px-6 py-3 font-semibold', cls)}>
                    {label} <ArrowRight className="size-4" aria-hidden />
                </A>
            );
            // Sprint 25g · a layout the member picked wins over the design's own top section.
            if (layout === 'centered') {
                return (
                    <section className={cn('px-4 pt-14 pb-16 text-center @2xl:pt-20', dark ? 'bg-[#1A1617] text-white' : 'bg-[var(--accent-soft)]')}>
                        <Photo ctx={ctx} className="mx-auto w-36 rounded-full border-4 border-white shadow-lg @2xl:w-44" />
                        <h1 className={cn('mx-auto mt-8 max-w-3xl text-4xl font-bold tracking-tight @2xl:text-6xl', heading)}>{d.headline}</h1>
                        <p className={cn('mx-auto mt-5 max-w-2xl text-lg', dark ? 'text-white/70' : 'text-slate-600')}>{d.subheadline}</p>
                        <div className="mt-8">{button('bg-[var(--accent)] text-white')}</div>
                    </section>
                );
            }
            if (layout === null && site.template === 'elegant') {
                return (
                    <section className="px-4 pt-14 pb-16 text-center @2xl:pt-20">
                        <Photo ctx={ctx} className="mx-auto w-44 rounded-t-full border border-[var(--accent)]/40 p-1.5 @2xl:w-56" />
                        <p className="mt-8 text-xs font-semibold tracking-[0.3em] text-[var(--accent)] uppercase">{w.distributor}</p>
                        <h1 className={cn('mx-auto mt-3 max-w-3xl text-4xl tracking-tight @2xl:text-6xl', heading)}>{d.headline}</h1>
                        <span className="mx-auto mt-6 block h-px w-20 bg-[var(--accent)]" aria-hidden />
                        <p className="mx-auto mt-6 max-w-2xl text-lg text-slate-600">{d.subheadline}</p>
                        <div className="mt-8">{button('border border-[var(--accent)] text-[var(--accent)]')}</div>
                    </section>
                );
            }
            if (layout === null && site.template === 'spotlight') {
                return (
                    <section className="bg-[linear-gradient(135deg,var(--accent),#111827)] px-4 pt-16 pb-20 text-center text-white @2xl:pt-24">
                        <Photo ctx={ctx} className="mx-auto w-40 rounded-full ring-8 ring-white/20 @2xl:w-52" />
                        <h1 className={cn('mx-auto mt-8 max-w-4xl text-5xl font-extrabold tracking-tight @2xl:text-7xl', heading)}>{d.headline}</h1>
                        <p className="mx-auto mt-5 max-w-2xl text-lg text-white/80">{d.subheadline}</p>
                        <div className="mt-8 flex flex-wrap justify-center gap-3">
                            {button('bg-white text-[var(--accent)]')}
                            <a href="#contact" className="rounded-full border border-white/40 px-6 py-3 font-semibold">
                                {w.contact}
                            </a>
                        </div>
                    </section>
                );
            }
            if (layout === null && site.template === 'boutique') {
                return (
                    <section className="bg-[var(--accent-soft)]">
                        <div className="mx-auto grid max-w-6xl items-stretch @2xl:grid-cols-2">
                            <Photo ctx={ctx} className="aspect-[4/5] w-full @2xl:aspect-auto @2xl:h-full" />
                            <div className="flex flex-col justify-center px-6 py-12 @2xl:px-12">
                                <p className="text-xs font-semibold tracking-[0.3em] text-[var(--accent)] uppercase">{w.distributor}</p>
                                <h1 className={cn('mt-4 text-4xl tracking-tight @2xl:text-6xl', heading)}>{d.headline}</h1>
                                <p className="mt-5 text-lg text-slate-600">{d.subheadline}</p>
                                <div className="mt-8">{button('bg-[#231F20] text-white')}</div>
                            </div>
                        </div>
                    </section>
                );
            }
            const photoLeft = layout === 'photo-left' || (layout === null && site.template === 'fresh');
            if (layout === null && minimal) {
                return (
                    <section className="px-4 pt-14 pb-14 @2xl:pt-24 @2xl:pb-20">
                        <div className="mx-auto max-w-3xl">
                            <Photo ctx={ctx} className="w-24 rounded-full @2xl:w-28" />
                            <h1 className={cn('mt-8 text-4xl font-semibold tracking-tight @2xl:text-5xl', heading)}>{d.headline}</h1>
                            <p className="mt-4 max-w-2xl text-lg text-slate-600">{d.subheadline}</p>
                            <A
                                ctx={ctx}
                                href={href}
                                className="mt-8 inline-flex items-center gap-2 rounded-full border-2 border-[var(--accent)] px-6 py-2.5 font-semibold text-[var(--accent)]"
                            >
                                {label} <ArrowRight className="size-4" aria-hidden />
                            </A>
                        </div>
                    </section>
                );
            }
            if (layout === null && site.template === 'classic') {
                return (
                    <section className="px-4 pt-14 pb-16 text-center @2xl:pt-20">
                        <Photo ctx={ctx} className="mx-auto w-40 rounded-full border-4 border-white shadow-lg @2xl:w-52" />
                        <h1 className={cn('mx-auto mt-8 max-w-3xl text-4xl font-bold tracking-tight @2xl:text-6xl', heading)}>{d.headline}</h1>
                        <p className="mx-auto mt-5 max-w-2xl text-lg text-slate-600">{d.subheadline}</p>
                        <A
                            ctx={ctx}
                            href={href}
                            className="mt-8 inline-flex items-center gap-2 rounded-full bg-[var(--accent)] px-6 py-3 font-semibold text-white"
                        >
                            {label} <ArrowRight className="size-4" aria-hidden />
                        </A>
                    </section>
                );
            }
            return (
                <section
                    className={cn(
                        'px-4 py-14 @2xl:py-24',
                        dark
                            ? 'bg-[#1A1617] text-white'
                            : site.template === 'fresh'
                              ? 'bg-[radial-gradient(circle_at_20%_20%,var(--accent-soft),white_60%)]'
                              : 'bg-[var(--accent-soft)]',
                    )}
                >
                    <div
                        className={cn(
                            'mx-auto grid max-w-5xl items-center gap-10',
                            photoLeft ? '@2xl:grid-cols-[1fr_1.2fr]' : '@2xl:grid-cols-[1.2fr_1fr]',
                        )}
                    >
                        <div className={cn(photoLeft && '@2xl:order-2')}>
                            <h1 className={cn('font-bold tracking-tight', heading, dark ? 'text-5xl @2xl:text-7xl' : 'text-4xl @2xl:text-6xl')}>
                                {d.headline}
                            </h1>
                            <p className={cn('mt-5 max-w-xl text-lg', dark ? 'text-white/70' : 'text-slate-600')}>{d.subheadline}</p>
                            <div className="mt-8 flex flex-wrap gap-3">
                                <A
                                    ctx={ctx}
                                    href={href}
                                    className="inline-flex items-center gap-2 rounded-full bg-[var(--accent)] px-6 py-3 font-semibold text-white"
                                >
                                    {label} <ArrowRight className="size-4" aria-hidden />
                                </A>
                                <a
                                    href="#contact"
                                    className={cn(
                                        'rounded-full border px-6 py-3 font-semibold',
                                        dark ? 'border-white/30' : 'border-slate-300 bg-white',
                                    )}
                                >
                                    {w.contact}
                                </a>
                            </div>
                        </div>
                        <Photo
                            ctx={ctx}
                            className={cn(
                                'w-full max-w-[15rem] justify-self-center @2xl:max-w-sm',
                                dark
                                    ? 'rounded-2xl ring-4 ring-[var(--accent)]'
                                    : site.template === 'fresh'
                                      ? 'rounded-full shadow-xl ring-8 ring-white'
                                      : 'rounded-[2rem] shadow-xl',
                            )}
                        />
                    </div>
                </section>
            );
        }
        case 'story':
            return (
                <section className={band}>
                    <div className={cn('mx-auto max-w-3xl', (layout === 'centered' || (layout === null && centred)) && 'text-center')}>
                        {title(d.title, layout === 'centered' || (layout === null && centred))}
                        <p className={cn('mt-6 text-lg leading-relaxed whitespace-pre-line', dark && alt ? 'text-white/80' : 'text-slate-700')}>
                            {d.body}
                        </p>
                    </div>
                </section>
            );
        case 'books':
        case 'clothing': {
            const books = section.type === 'books';
            const Icon = books ? BookOpen : Shirt;
            const stacked = layout === 'stacked';
            const imageRight = layout === 'image-right' || (layout === null && !books);
            return (
                <section className={band}>
                    <div className={cn('mx-auto grid max-w-5xl items-center gap-8', stacked ? 'max-w-3xl text-center' : '@2xl:grid-cols-2')}>
                        <div
                            className={cn(
                                'flex aspect-[4/3] items-center justify-center rounded-3xl bg-[var(--accent-soft)]',
                                stacked && 'aspect-[16/7]',
                                !stacked && imageRight && '@2xl:order-2',
                            )}
                        >
                            <Icon className="size-24 text-[var(--accent)]" aria-hidden />
                        </div>
                        <div>
                            {title(d.title, stacked)}
                            <p className={cn('mt-4 text-lg', dark && alt ? 'text-white/70' : 'text-slate-600')}>{d.note}</p>
                            {books && (
                                <p className="mt-6">
                                    <span className={cn('text-4xl font-bold', heading)}>{ctx.prices.books}</span>{' '}
                                    <span className="text-slate-500">{w.perBook}</span>
                                    <span className="block text-sm text-slate-500">
                                        {w.monthly} · {w.shipping.replace(':price', ctx.prices.shippingUs)}
                                    </span>
                                </p>
                            )}
                            <A
                                ctx={ctx}
                                href={books ? ctx.links.books : ctx.links.shop}
                                className="mt-6 inline-flex items-center gap-2 rounded-full bg-[var(--accent)] px-5 py-2.5 font-semibold text-white"
                            >
                                {books ? w.books : w.shopNow} <ArrowRight className="size-4" aria-hidden />
                            </A>
                        </div>
                    </div>
                </section>
            );
        }
        case 'how':
            return (
                <section className={band}>
                    <div className="mx-auto max-w-5xl">
                        {title(d.title)}
                        <ol className={cn('mt-8 grid gap-4', layout === 'list' ? 'mx-auto max-w-2xl' : '@xl:grid-cols-2 @4xl:grid-cols-4')}>
                            {w.steps.map(([t, text], i) => (
                                <li key={t} className={cn('rounded-2xl border p-5', dark && alt ? 'border-white/10 bg-white/5' : 'bg-white')}>
                                    <span className="flex size-9 items-center justify-center rounded-full bg-[var(--accent)] font-bold text-white">
                                        {i + 1}
                                    </span>
                                    <p className={cn('mt-4 font-semibold', heading)}>{t}</p>
                                    <p className={cn('mt-1 text-sm', dark && alt ? 'text-white/70' : 'text-slate-600')}>{text}</p>
                                </li>
                            ))}
                        </ol>
                    </div>
                </section>
            );
        case 'faq':
            return (
                <section className={band}>
                    <div className="mx-auto max-w-3xl">
                        {title(d.title)}
                        <div className="mt-8 divide-y rounded-2xl border bg-white text-[#231F20]">
                            {(d.items ?? []).map((key) =>
                                ctx.faq[key] ? (
                                    <details key={key} className="group p-5">
                                        <summary className="cursor-pointer list-none font-semibold">{ctx.faq[key].q}</summary>
                                        <p className="mt-2 text-slate-600">
                                            {ctx.faq[key].a}{' '}
                                            {key === 'income' && (
                                                <A
                                                    ctx={ctx}
                                                    href={ctx.links.disclosure}
                                                    className="font-medium text-[var(--accent)] underline underline-offset-4"
                                                >
                                                    {w.disclosure}
                                                </A>
                                            )}
                                        </p>
                                    </details>
                                ) : null,
                            )}
                        </div>
                    </div>
                </section>
            );
        case 'video':
            return d.url ? (
                <section className={band}>
                    <div className="mx-auto max-w-4xl">
                        {title(d.title)}
                        <div className="mt-8 aspect-video overflow-hidden rounded-2xl bg-black">
                            <iframe
                                src={d.url}
                                title={d.title || 'Video'}
                                className="size-full"
                                loading="lazy"
                                allow="accelerometer; encrypted-media; picture-in-picture"
                                allowFullScreen
                                referrerPolicy="strict-origin-when-cross-origin"
                            />
                        </div>
                    </div>
                </section>
            ) : null;
        case 'social': {
            const items = [
                ['instagram', Instagram, 'Instagram'],
                ['facebook', Facebook, 'Facebook'],
                ['tiktok', Music2, 'TikTok'],
                ['youtube', Youtube, 'YouTube'],
            ] as const;
            const links = items.filter(([k]) => d[k]);
            if (links.length === 0 && !d.whatsapp) {
                return null;
            }
            return (
                <section className={cn(band, 'py-10 @2xl:py-12')}>
                    <div className="mx-auto flex max-w-5xl flex-wrap items-center justify-center gap-3">
                        <span className={cn('mr-2 font-semibold', heading)}>{w.follow}</span>
                        {links.map(([k, Icon, label]) => (
                            <A
                                key={k}
                                ctx={ctx}
                                href={d[k]}
                                className="inline-flex items-center gap-2 rounded-full border bg-white px-4 py-2 text-sm font-medium text-[#231F20]"
                            >
                                <Icon className="size-4" aria-hidden /> {label}
                            </A>
                        ))}
                        {d.whatsapp && (
                            <A
                                ctx={ctx}
                                href={`https://wa.me/${d.whatsapp}`}
                                className="inline-flex items-center gap-2 rounded-full border bg-white px-4 py-2 text-sm font-medium text-[#231F20]"
                            >
                                <MessageCircle className="size-4" aria-hidden /> WhatsApp
                            </A>
                        )}
                    </div>
                </section>
            );
        }
        case 'contact':
            return <Contact ctx={ctx} title={d.title} intro={d.intro} className={band} />;
        case 'banner': {
            const banner = ctx.banners?.[d.banner ?? ''];
            if (!banner) {
                return null;
            }
            const [label, href] = banner.cta ? cta[banner.cta] : [null, null];
            const tone = {
                accent: 'bg-[var(--accent)] text-white',
                dark: 'bg-[#1A1617] text-white',
                light: 'bg-[var(--accent-soft)] text-[#231F20]',
                celebrate: 'bg-[linear-gradient(120deg,var(--accent),#F59E0B)] text-white',
            }[banner.tone];
            return (
                <section className="px-4 py-8">
                    <div
                        className={cn(
                            'mx-auto flex max-w-5xl flex-col items-start gap-4 rounded-3xl px-6 py-8 @2xl:flex-row @2xl:items-center @2xl:px-10',
                            tone,
                        )}
                    >
                        <div className="flex-1">
                            <p className={cn('text-2xl font-bold tracking-tight @2xl:text-3xl', heading)}>{banner.title}</p>
                            <p className="mt-2 opacity-85">{banner.text}</p>
                        </div>
                        {label && href && (
                            <A
                                ctx={ctx}
                                href={href}
                                className={cn(
                                    'inline-flex shrink-0 items-center gap-2 rounded-full px-5 py-2.5 font-semibold',
                                    banner.tone === 'light' ? 'bg-[var(--accent)] text-white' : 'bg-white text-[#231F20]',
                                )}
                            >
                                {label} <ArrowRight className="size-4" aria-hidden />
                            </A>
                        )}
                    </div>
                </section>
            );
        }
        case 'join':
            return (
                <section className="bg-[var(--accent)] px-4 py-14 text-center text-white @2xl:py-20">
                    <h2 className={cn('text-3xl font-bold tracking-tight @2xl:text-4xl', heading)}>{d.title}</h2>
                    <p className="mx-auto mt-4 max-w-2xl text-white/85">{d.text}</p>
                    <A
                        ctx={ctx}
                        href={ctx.links.join}
                        className="mt-8 inline-flex items-center gap-2 rounded-full bg-white px-6 py-3 font-semibold text-[var(--accent)]"
                    >
                        {w.joinNow} <ArrowRight className="size-4" aria-hidden />
                    </A>
                </section>
            );
        default:
            return null;
    }
}

function Contact({ ctx, title, intro, className }: { ctx: Ctx; title: string; intro: string; className: string }) {
    const { w, heading } = ctx;
    const page = usePage<{ flash?: { asked?: boolean } }>().props;
    const form = useForm({ name: '', email: '', phone: '', message: '', consent_email: true, consent_sms: false, website: '' });
    const field =
        'w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-[#231F20] outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent)]/30';
    const live = ctx.mode === 'live';

    return (
        <section id="contact" className={className}>
            <div className="mx-auto max-w-2xl">
                <h2 className={cn('text-3xl font-bold tracking-tight @2xl:text-4xl', heading, ctx.site.template === 'classic' && 'text-center')}>
                    {title}
                </h2>
                <p className={cn('mt-3 text-slate-600', ctx.site.template === 'classic' && 'text-center')}>{intro}</p>
                {page.flash?.asked && live ? (
                    <p role="status" className="mt-8 rounded-2xl bg-[var(--accent-soft)] p-5 font-medium text-[var(--accent)]">
                        {w.sent}
                    </p>
                ) : (
                    <form
                        className="mt-8 grid gap-3 rounded-2xl border bg-white p-5 text-[#231F20] @xl:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (live) {
                                form.post(ctx.links.ask, { preserveScroll: true, onSuccess: () => form.reset() });
                            }
                        }}
                    >
                        <label className="grid gap-1 text-sm font-medium">
                            {w.name}
                            <input
                                required
                                maxLength={80}
                                className={field}
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                            />
                        </label>
                        <label className="grid gap-1 text-sm font-medium">
                            {w.email}
                            <input
                                type="email"
                                maxLength={190}
                                className={field}
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                            />
                        </label>
                        <label className="grid gap-1 text-sm font-medium @xl:col-span-2">
                            {w.phone}
                            <input
                                type="tel"
                                maxLength={25}
                                className={field}
                                value={form.data.phone}
                                onChange={(e) => form.setData('phone', e.target.value)}
                            />
                        </label>
                        <label className="grid gap-1 text-sm font-medium @xl:col-span-2">
                            {w.message}
                            <textarea
                                required
                                minLength={5}
                                maxLength={1000}
                                rows={4}
                                className={field}
                                value={form.data.message}
                                onChange={(e) => form.setData('message', e.target.value)}
                            />
                        </label>
                        <input
                            type="text"
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                            aria-hidden
                            className="hidden"
                            value={form.data.website}
                            onChange={(e) => form.setData('website', e.target.value)}
                        />
                        <label className="flex items-start gap-2 text-xs text-slate-600 @xl:col-span-2">
                            <input
                                type="checkbox"
                                className="mt-0.5"
                                checked={form.data.consent_email}
                                onChange={(e) => form.setData('consent_email', e.target.checked)}
                            />{' '}
                            {w.consentEmail}
                        </label>
                        <label className="flex items-start gap-2 text-xs text-slate-600 @xl:col-span-2">
                            <input
                                type="checkbox"
                                className="mt-0.5"
                                checked={form.data.consent_sms}
                                onChange={(e) => form.setData('consent_sms', e.target.checked)}
                            />{' '}
                            {w.consentSms}
                        </label>
                        {Object.values(form.errors)[0] && <p className="text-sm text-red-700 @xl:col-span-2">{Object.values(form.errors)[0]}</p>}
                        <div className="flex items-center gap-3 @xl:col-span-2">
                            <button
                                type="submit"
                                disabled={form.processing || !live}
                                className="rounded-full bg-[var(--accent)] px-6 py-2.5 font-semibold text-white disabled:opacity-60"
                            >
                                {w.send}
                            </button>
                            {!live && <span className="text-xs text-slate-500">{w.previewForm}</span>}
                        </div>
                    </form>
                )}
            </div>
        </section>
    );
}
