import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import {
    BookOpen,
    CalendarDays,
    Check,
    ChevronDown,
    Globe2,
    GraduationCap,
    Heart,
    Phone,
    Quote,
    Shield,
    Shirt,
    Sparkles,
    Star,
    Truck,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { type ReactNode } from 'react';
import { items, str, type Block, type SiteChromeProps } from './types';

const ICONS: Record<string, LucideIcon> = {
    book: BookOpen,
    shirt: Shirt,
    users: Users,
    shield: Shield,
    globe: Globe2,
    heart: Heart,
    star: Star,
    truck: Truck,
    graduation: GraduationCap,
    sparkles: Sparkles,
    phone: Phone,
    calendar: CalendarDays,
};

type Ctx = Pick<SiteChromeProps, 'prices' | 'sponsor' | 'shopUrl'>;

/** Renders the blocks of a website page. Used by the live site and by the builder's preview. */
export default function Blocks({ blocks, ctx, updated }: { blocks: Block[]; ctx: Ctx; updated?: string | null }) {
    return (
        <>
            {blocks.map((b) => (
                <BlockView key={b.id} block={b} ctx={ctx} updated={updated} />
            ))}
        </>
    );
}

export function BlockView({ block, ctx, updated }: { block: Block; ctx: Ctx; updated?: string | null }) {
    const d = block.data;
    switch (block.type) {
        case 'hero':
            return <Hero d={d} />;
        case 'rich_text':
            return (
                <Section>
                    <div className={cn('mx-auto', str(d, 'width') === 'wide' ? 'max-w-5xl' : 'max-w-3xl')}>
                        {str(d, 'heading') && <H2>{str(d, 'heading')}</H2>}
                        <Rich html={str(d, 'html')} className={str(d, 'heading') ? 'mt-6' : ''} />
                    </div>
                </Section>
            );
        case 'image_text':
            return <ImageText d={d} />;
        case 'features':
            return (
                <Section tone="muted">
                    <Heading eyebrow="" title={str(d, 'heading')} intro={str(d, 'intro')} />
                    <div className={cn('mt-12 grid gap-6 sm:grid-cols-2', items(d, 'items').length >= 4 ? 'lg:grid-cols-4' : 'lg:grid-cols-3')}>
                        {items(d, 'items').map((it, i) => {
                            const Icon = ICONS[it.icon] ?? Sparkles;
                            return (
                                <article key={i} className="rounded-2xl border border-black/5 bg-white p-7 shadow-[0_1px_2px_rgba(0,0,0,0.04)]">
                                    <span className="grid size-12 place-items-center rounded-xl bg-[#990000]/8 text-[#990000]">
                                        <Icon className="size-6" aria-hidden="true" />
                                    </span>
                                    <h3 className="mt-5 text-lg font-semibold">{it.title}</h3>
                                    <p className="mt-2 leading-relaxed text-[#231F20]/70">{it.text}</p>
                                </article>
                            );
                        })}
                    </div>
                </Section>
            );
        case 'steps':
            return (
                <Section>
                    <Heading eyebrow="" title={str(d, 'heading')} intro={str(d, 'intro')} />
                    <ol className={cn('mt-12 grid gap-8 sm:grid-cols-2', items(d, 'items').length >= 4 ? 'lg:grid-cols-4' : 'lg:grid-cols-3')}>
                        {items(d, 'items').map((it, i) => (
                            <li key={i} className="relative">
                                <span className="grid size-11 place-items-center rounded-full bg-[#231F20] text-sm font-bold text-white">
                                    {i + 1}
                                </span>
                                <h3 className="mt-4 text-lg font-semibold">{it.title}</h3>
                                <p className="mt-2 leading-relaxed text-[#231F20]/70">{it.text}</p>
                            </li>
                        ))}
                    </ol>
                </Section>
            );
        case 'stats':
            return (
                <Section tone="dark">
                    {str(d, 'heading') && <H2 className="text-center text-white">{str(d, 'heading')}</H2>}
                    <dl className="mt-10 grid gap-8 text-center sm:grid-cols-2 lg:grid-cols-4">
                        {items(d, 'items').map((it, i) => (
                            <div key={i}>
                                <dt className="text-sm text-white/65">{it.label}</dt>
                                <dd className="mt-1 text-4xl font-bold tracking-tight text-white">{it.value}</dd>
                            </div>
                        ))}
                    </dl>
                </Section>
            );
        case 'testimonials':
            return (
                <Section tone="muted">
                    <Heading eyebrow="" title={str(d, 'heading')} intro="" />
                    <div className="mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                        {items(d, 'items').map((it, i) => (
                            <figure
                                key={i}
                                className="flex flex-col rounded-2xl bg-white p-7 shadow-[0_1px_2px_rgba(0,0,0,0.04)] ring-1 ring-black/5"
                            >
                                <Quote className="size-7 text-[#990000]" aria-hidden="true" />
                                <blockquote className="mt-4 flex-1 leading-relaxed text-[#231F20]/80">{it.quote}</blockquote>
                                <figcaption className="mt-6">
                                    <span className="block font-semibold">{it.name}</span>
                                    {it.role && <span className="text-sm text-[#231F20]/60">{it.role}</span>}
                                </figcaption>
                            </figure>
                        ))}
                    </div>
                </Section>
            );
        case 'faq':
            return (
                <Section>
                    <div className="mx-auto max-w-3xl">
                        <H2 className="text-center">{str(d, 'heading')}</H2>
                        <div className="mt-10 divide-y divide-black/10 border-y border-black/10">
                            {items(d, 'items').map((it, i) => (
                                <details key={i} className="group py-5">
                                    <summary className="flex cursor-pointer list-none items-center justify-between gap-4 text-left text-lg font-medium">
                                        {it.question}
                                        <ChevronDown className="size-5 shrink-0 transition-transform group-open:rotate-180" aria-hidden="true" />
                                    </summary>
                                    <p className="mt-3 leading-relaxed text-[#231F20]/70">{it.answer}</p>
                                </details>
                            ))}
                        </div>
                    </div>
                </Section>
            );
        case 'cta':
            return <Cta d={d} />;
        case 'gallery':
            return (
                <Section>
                    {str(d, 'heading') && <H2 className="text-center">{str(d, 'heading')}</H2>}
                    <div className="mt-10 grid grid-cols-2 gap-4 md:grid-cols-3">
                        {items(d, 'items')
                            .filter((it) => it.image)
                            .map((it, i) => (
                                <figure key={i} className="overflow-hidden rounded-xl bg-black/5">
                                    <img src={it.image} alt={it.caption} loading="lazy" className="aspect-[4/3] w-full object-cover" />
                                    {it.caption && <figcaption className="px-3 py-2 text-sm text-[#231F20]/70">{it.caption}</figcaption>}
                                </figure>
                            ))}
                    </div>
                </Section>
            );
        case 'video':
            return <Video d={d} />;
        case 'books':
            return <BooksPrices d={d} ctx={ctx} />;
        case 'legal':
            return (
                <Section>
                    <div className="mx-auto max-w-3xl">
                        {(str(d, 'updated') || updated) && (
                            <p className="mb-8 text-sm text-[#231F20]/60">
                                {__('Last updated:')} {str(d, 'updated') || updated}
                            </p>
                        )}
                        <Rich html={str(d, 'html')} />
                    </div>
                </Section>
            );
        default:
            return null;
    }
}

// ---- pieces ---------------------------------------------------------------------------

function Section({ children, tone = 'plain', id }: { children: ReactNode; tone?: 'plain' | 'muted' | 'dark'; id?: string }) {
    return (
        <section
            id={id}
            className={cn(
                'px-4 py-16 sm:px-6 sm:py-20 lg:px-8 lg:py-24',
                tone === 'muted' && 'bg-[#F6F5F4]',
                tone === 'dark' && 'bg-[#231F20] text-white',
            )}
        >
            <div className="mx-auto max-w-7xl">{children}</div>
        </section>
    );
}

function H2({ children, className }: { children: ReactNode; className?: string }) {
    return <h2 className={cn('text-3xl font-semibold tracking-tight text-balance sm:text-4xl', className)}>{children}</h2>;
}

function Heading({ eyebrow, title, intro }: { eyebrow: string; title: string; intro: string }) {
    if (!title && !intro) return null;
    return (
        <div className="mx-auto max-w-2xl text-center">
            {eyebrow && <p className="text-xs font-semibold tracking-[0.2em] text-[#990000] uppercase">{eyebrow}</p>}
            {title && <H2>{title}</H2>}
            {intro && <p className="mt-4 text-lg leading-relaxed text-pretty text-[#231F20]/70">{intro}</p>}
        </div>
    );
}

export function Rich({ html, className }: { html: string; className?: string }) {
    // Cleaned on the server (App\Domain\Website\RichText) before it is ever stored.
    return <div className={cn('cng-prose text-base sm:text-lg', className)} dangerouslySetInnerHTML={{ __html: html }} />;
}

function SmartLink({ href, className, children }: { href: string; className: string; children: ReactNode }) {
    if (!href) return null;
    return /^(https?:|mailto:|tel:)/.test(href) ? (
        <a href={href} className={className} rel="noopener">
            {children}
        </a>
    ) : (
        <Link href={href} className={className}>
            {children}
        </Link>
    );
}

function BrandPicture({ className }: { className?: string }) {
    return (
        <div aria-hidden="true" className={cn('relative grid place-items-center overflow-hidden rounded-3xl bg-[#231F20]', className)}>
            <div className="absolute inset-0 bg-[radial-gradient(60%_60%_at_30%_20%,rgba(153,0,0,0.6),transparent_70%)]" />
            <img src="/brand/seal-512.png" alt="" className="relative w-1/2 max-w-[260px] opacity-90" />
        </div>
    );
}

function Hero({ d }: { d: Block['data'] }) {
    const style = str(d, 'style');
    const dark = style !== 'light';
    const image = str(d, 'image');
    const buttons = (
        <div className="mt-9 flex flex-col gap-3 sm:flex-row">
            <SmartLink
                href={str(d, 'primary_url')}
                className={cn(
                    'rounded-md px-7 py-3.5 text-center text-base font-semibold shadow-sm',
                    style === 'crimson' ? 'bg-white text-[#990000] hover:bg-white/90' : 'bg-[#990000] text-white hover:bg-[#7d0000]',
                )}
            >
                {str(d, 'primary_label')}
            </SmartLink>
            <SmartLink
                href={str(d, 'secondary_url')}
                className={cn(
                    'rounded-md px-7 py-3.5 text-center text-base font-semibold ring-1',
                    dark ? 'text-white ring-white/30 hover:bg-white/10' : 'text-[#231F20] ring-black/15 hover:bg-black/5',
                )}
            >
                {str(d, 'secondary_label')}
            </SmartLink>
        </div>
    );

    if (!dark && !image) {
        return (
            <section className="border-b border-black/5 bg-[#F6F5F4] px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
                <div className="mx-auto max-w-3xl text-center">
                    {str(d, 'eyebrow') && <p className="text-xs font-semibold tracking-[0.2em] text-[#990000] uppercase">{str(d, 'eyebrow')}</p>}
                    <h1 className="mt-4 text-4xl font-semibold tracking-tight text-balance sm:text-5xl">{str(d, 'heading')}</h1>
                    {str(d, 'text') && <p className="mt-5 text-lg leading-relaxed text-pretty text-[#231F20]/70">{str(d, 'text')}</p>}
                    {(str(d, 'primary_label') || str(d, 'secondary_label')) && <div className="flex justify-center">{buttons}</div>}
                </div>
            </section>
        );
    }

    return (
        <section
            className={cn(
                'relative overflow-hidden px-4 sm:px-6 lg:px-8',
                style === 'crimson' ? 'bg-[#990000] text-white' : dark ? 'bg-[#231F20] text-white' : 'bg-[#F6F5F4] text-[#231F20]',
            )}
        >
            {style === 'dark' && (
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 bg-[radial-gradient(55%_60%_at_10%_0%,rgba(153,0,0,0.55),transparent_70%),radial-gradient(40%_50%_at_100%_100%,rgba(153,0,0,0.35),transparent_70%)]"
                />
            )}
            <div className="relative mx-auto grid max-w-7xl items-center gap-12 py-20 sm:py-24 lg:grid-cols-[1.1fr_1fr] lg:py-32">
                <div>
                    {str(d, 'eyebrow') && (
                        <p className={cn('text-xs font-semibold tracking-[0.22em] uppercase', dark ? 'text-[#ff9a9a]' : 'text-[#990000]')}>
                            {str(d, 'eyebrow')}
                        </p>
                    )}
                    <h1 className="mt-5 text-4xl leading-[1.08] font-semibold tracking-tight text-balance sm:text-5xl lg:text-6xl">
                        {str(d, 'heading')}
                    </h1>
                    {str(d, 'text') && (
                        <p className={cn('mt-6 max-w-xl text-lg leading-relaxed text-pretty', dark ? 'text-white/75' : 'text-[#231F20]/70')}>
                            {str(d, 'text')}
                        </p>
                    )}
                    {buttons}
                </div>
                {image ? (
                    <img src={image} alt="" className="aspect-[4/3] w-full rounded-3xl object-cover shadow-2xl" />
                ) : (
                    <div className="relative hidden aspect-square w-full max-w-md justify-self-end lg:block">
                        <img
                            src="/brand/seal-512.png"
                            alt=""
                            aria-hidden="true"
                            className="absolute inset-0 m-auto w-full opacity-95 drop-shadow-2xl"
                        />
                    </div>
                )}
            </div>
        </section>
    );
}

function ImageText({ d }: { d: Block['data'] }) {
    const image = str(d, 'image');
    const left = str(d, 'side') === 'left';
    return (
        <Section>
            <div className="grid items-center gap-12 lg:grid-cols-2 lg:gap-16">
                <div className={cn(left && 'lg:order-2')}>
                    {str(d, 'eyebrow') && <p className="text-xs font-semibold tracking-[0.2em] text-[#990000] uppercase">{str(d, 'eyebrow')}</p>}
                    {str(d, 'heading') && <H2 className="mt-3">{str(d, 'heading')}</H2>}
                    <Rich html={str(d, 'html')} className="mt-6" />
                    {str(d, 'button_label') && (
                        <div className="mt-8">
                            <SmartLink
                                href={str(d, 'button_url')}
                                className="inline-flex items-center rounded-md bg-[#231F20] px-6 py-3 text-base font-semibold text-white hover:bg-black"
                            >
                                {str(d, 'button_label')}
                            </SmartLink>
                        </div>
                    )}
                </div>
                {image ? (
                    <img src={image} alt="" loading="lazy" className={cn('aspect-[4/3] w-full rounded-3xl object-cover', left && 'lg:order-1')} />
                ) : (
                    <BrandPicture className={cn('aspect-[4/3] w-full', left && 'lg:order-1')} />
                )}
            </div>
        </Section>
    );
}

function Cta({ d }: { d: Block['data'] }) {
    const style = str(d, 'style');
    return (
        <section className="px-4 py-16 sm:px-6 lg:px-8">
            <div
                className={cn(
                    'relative mx-auto max-w-6xl overflow-hidden rounded-3xl px-6 py-14 text-center sm:px-12 sm:py-16',
                    style === 'crimson' && 'bg-[#990000] text-white',
                    style === 'dark' && 'bg-[#231F20] text-white',
                    style === 'light' && 'bg-[#F6F5F4] text-[#231F20] ring-1 ring-black/5',
                )}
            >
                <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{str(d, 'heading')}</h2>
                {str(d, 'text') && (
                    <p className={cn('mx-auto mt-4 max-w-2xl text-lg', style === 'light' ? 'text-[#231F20]/70' : 'text-white/80')}>
                        {str(d, 'text')}
                    </p>
                )}
                {str(d, 'button_label') && (
                    <div className="mt-8">
                        <SmartLink
                            href={str(d, 'button_url')}
                            className={cn(
                                'inline-block rounded-md px-7 py-3.5 text-base font-semibold shadow-sm',
                                style === 'light' ? 'bg-[#990000] text-white hover:bg-[#7d0000]' : 'bg-white text-[#231F20] hover:bg-white/90',
                            )}
                        >
                            {str(d, 'button_label')}
                        </SmartLink>
                    </div>
                )}
                {style !== 'light' && (
                    <p className="mt-6 text-sm text-white/70">
                        <Link href="/income-disclosure" className="underline underline-offset-4">
                            {__('Income Disclosure Statement')}
                        </Link>
                    </p>
                )}
            </div>
        </section>
    );
}

/** YouTube (privacy-enhanced) and Vimeo addresses become an embedded player; anything else is ignored. */
export function embedUrl(url: string): string | null {
    const yt = url.match(
        /^https:\/\/(?:www\.)?(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/|youtube\.com\/shorts\/)([A-Za-z0-9_-]{6,20})/,
    );
    if (yt) return `https://www.youtube-nocookie.com/embed/${yt[1]}`;
    const vimeo = url.match(/^https:\/\/(?:www\.)?vimeo\.com\/(\d{4,12})/);
    if (vimeo) return `https://player.vimeo.com/video/${vimeo[1]}?dnt=1`;
    return null;
}

function Video({ d }: { d: Block['data'] }) {
    const src = embedUrl(str(d, 'url'));
    return (
        <Section>
            <div className="mx-auto max-w-4xl">
                {str(d, 'heading') && <H2 className="text-center">{str(d, 'heading')}</H2>}
                {src ? (
                    <div className="mt-10 aspect-video overflow-hidden rounded-2xl bg-black shadow-xl">
                        <iframe
                            src={src}
                            title={str(d, 'heading') || __('Video')}
                            className="size-full"
                            loading="lazy"
                            allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen"
                            allowFullScreen
                        />
                    </div>
                ) : (
                    <p className="mt-6 text-center text-sm text-[#231F20]/60">{__('Add a YouTube or Vimeo address to show the video.')}</p>
                )}
                {str(d, 'caption') && <p className="mt-4 text-center text-sm text-[#231F20]/60">{str(d, 'caption')}</p>}
            </div>
        </Section>
    );
}

function BooksPrices({ d, ctx }: { d: Block['data']; ctx: Ctx }) {
    const p = ctx.prices;
    const instalments = p.join_fee_cents + p.instalment_cents * p.instalments;
    const cards = [
        {
            label: __('Books Package'),
            value: formatCents(p.books_cents),
            note: __('per book'),
            points: [
                __('One book, printed and shipped to you'),
                __('Monthly auto-ship or a one-time purchase'),
                __('Shipping :us US · :intl international', {
                    us: formatCents(p.shipping_us_cents),
                    intl: formatCents(p.shipping_international_cents),
                }),
            ],
            featured: true,
        },
        {
            label: __('Annual membership'),
            value: formatCents(p.lump_sum_cents),
            note: __('paid once a year'),
            points: [
                __('Or :join to join plus :n monthly payments of :each', {
                    join: formatCents(p.join_fee_cents),
                    n: p.instalments,
                    each: formatCents(p.instalment_cents),
                }),
                __(':total in total when paying monthly', { total: formatCents(instalments) }),
                __('Back office, training, and your own website'),
            ],
            featured: false,
        },
        {
            label: __('Billy Isaac clothing'),
            value: 'billyisaac.shop',
            note: __('official store'),
            points: [__('Shop through your sponsor’s link'), __('Same price for everyone'), __('Returns handled by the store')],
            featured: false,
            href: ctx.shopUrl,
        },
    ];

    return (
        <Section tone="muted">
            <Heading eyebrow="" title={str(d, 'heading')} intro={str(d, 'intro')} />
            <div className="mt-12 grid gap-6 lg:grid-cols-3">
                {cards.map((c) => (
                    <article
                        key={c.label}
                        className={cn(
                            'flex flex-col rounded-2xl p-8',
                            c.featured
                                ? 'bg-[#231F20] text-white shadow-xl ring-1 ring-[#990000]/40'
                                : 'bg-white shadow-[0_1px_2px_rgba(0,0,0,0.04)] ring-1 ring-black/5',
                        )}
                    >
                        <p className={cn('text-sm font-semibold tracking-wide uppercase', c.featured ? 'text-[#ff9a9a]' : 'text-[#990000]')}>
                            {c.label}
                        </p>
                        <p className="mt-4 text-4xl font-semibold tracking-tight">{c.value}</p>
                        <p className={cn('mt-1 text-sm', c.featured ? 'text-white/60' : 'text-[#231F20]/60')}>{c.note}</p>
                        <ul className="mt-6 flex-1 space-y-3">
                            {c.points.map((pt) => (
                                <li key={pt} className="flex gap-2.5 text-[15px]">
                                    <Check
                                        className={cn('mt-0.5 size-4 shrink-0', c.featured ? 'text-[#ff9a9a]' : 'text-[#990000]')}
                                        aria-hidden="true"
                                    />
                                    <span className={c.featured ? 'text-white/85' : 'text-[#231F20]/80'}>{pt}</span>
                                </li>
                            ))}
                        </ul>
                        {c.href ? (
                            <a
                                href={c.href}
                                rel="noopener"
                                className="mt-8 rounded-md px-5 py-3 text-center font-semibold ring-1 ring-black/15 hover:bg-black/5"
                            >
                                {__('Shop the collection')}
                            </a>
                        ) : (
                            <Link
                                href="/join"
                                className={cn(
                                    'mt-8 rounded-md px-5 py-3 text-center font-semibold',
                                    c.featured ? 'bg-[#990000] text-white hover:bg-[#7d0000]' : 'bg-[#231F20] text-white hover:bg-black',
                                )}
                            >
                                {__('Become a member')}
                            </Link>
                        )}
                    </article>
                ))}
            </div>
        </Section>
    );
}
