import AppLogoIcon from '@/components/app-logo-icon';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { type Prices, type SharedData, type SponsorSummary } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

interface Props {
    sponsor: SponsorSummary;
    shopUrl: string;
    prices: Prices;
}

const steps = [
    { title: 'Join', text: 'Create your account under your sponsor and pick an annual plan.' },
    { title: 'Get your book', text: 'Start a Books Package. Monthly auto-ship keeps you active every 30 days.' },
    { title: 'Share', text: 'Get your own link to the books and the Billy Isaac collection.' },
    { title: 'Earn on product sales', text: 'Commissions come from product purchases only, never from sign-ups or fees.' },
];

/** D0 · Public landing page, shown on every member's personal link. Copy and imagery are placeholders until CNG supplies them. */
export default function Welcome({ sponsor, shopUrl, prices }: Props) {
    const { auth } = usePage<SharedData>().props;
    const instalments = prices.join_fee_cents + prices.instalment_cents * prices.instalments;
    const joinLabel = sponsor.isRoot ? __('Join now') : __('Join with :name', { name: sponsor.name.split(' ')[0] });

    return (
        <>
            <Head title={__('Charm Network Global')} />
            <div className="min-h-screen bg-[#F4F5F7] text-[#15171C]">
                <section className="bg-[#15171C] text-white">
                    <header className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-5 sm:px-6">
                        <Link href="/" className="flex items-center gap-2 font-semibold">
                            <AppLogoIcon className="size-8 fill-current text-[#5FC7B2]" />
                            <span>{__('Charm Network Global')}</span>
                        </Link>
                        <nav className="flex items-center gap-2 text-sm sm:gap-5">
                            <a href="#books" className="hidden text-white/80 hover:text-white sm:inline">
                                {__('Books')}
                            </a>
                            <a href={shopUrl} className="hidden text-white/80 hover:text-white sm:inline" rel="noopener">
                                {__('Clothing')}
                            </a>
                            <a href="#how" className="hidden text-white/80 hover:text-white sm:inline">
                                {__('How it works')}
                            </a>
                            {auth.user ? (
                                <Link href={route('dashboard')} className="rounded-md border border-white/25 px-4 py-2.5 font-semibold">
                                    {__('Back office')}
                                </Link>
                            ) : (
                                <Link href={route('login')} className="rounded-md px-3 py-2.5 font-semibold text-white/90 hover:text-white">
                                    {__('Member login')}
                                </Link>
                            )}
                            <Link href="/join" className="bg-primary hidden rounded-md px-4 py-2.5 font-semibold sm:inline-block">
                                {joinLabel}
                            </Link>
                        </nav>
                    </header>

                    <div className="mx-auto grid max-w-6xl items-center gap-10 px-4 pt-8 pb-16 sm:px-6 lg:grid-cols-[1.15fr_1fr] lg:pt-14 lg:pb-24">
                        <div>
                            {!sponsor.isRoot && (
                                <p className="inline-flex items-center gap-2 rounded-full bg-white/10 py-1.5 pr-4 pl-1.5 text-sm">
                                    <span className="bg-primary grid size-7 place-items-center rounded-full text-xs font-bold" aria-hidden="true">
                                        {sponsor.name.slice(0, 1)}
                                    </span>
                                    {__('Invited by')} <strong>{sponsor.name}</strong> {__('· ID')} {sponsor.id}
                                </p>
                            )}
                            <h1 className="mt-6 text-4xl leading-tight font-bold tracking-tight sm:text-6xl">{__('Charm Network Global')}</h1>
                            <p className="mt-5 max-w-xl text-lg text-white/75">
                                {__('[Brand statement from CNG — what Charm Network Global stands for and who it is for.]')}
                            </p>
                            <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                                <Link href="/join" className="bg-primary rounded-md px-6 py-3.5 text-center text-base font-semibold">
                                    {__('Become a member')}
                                </Link>
                                <a
                                    href={shopUrl}
                                    rel="noopener"
                                    className="rounded-md border border-white/30 px-6 py-3.5 text-center text-base font-semibold"
                                >
                                    {__('Shop Billy Isaac clothing')}
                                </a>
                            </div>
                        </div>
                        <div className="grid aspect-[4/3] place-items-center rounded-2xl bg-white/5 text-sm text-white/50" aria-hidden="true">
                            {__('[Hero photo — book & Billy Isaac collection]')}
                        </div>
                    </div>
                </section>

                <section id="books" className="mx-auto grid max-w-6xl gap-4 px-4 py-14 sm:px-6 md:grid-cols-3">
                    {[
                        {
                            label: __('Books Package'),
                            value: formatCents(prices.books_cents),
                            text: __(
                                'One book, printed and shipped to you. Monthly auto-ship or a one-time purchase. Shipping :shipping_us_cents US · :shipping_international_cents international.',
                                {
                                    shipping_us_cents: formatCents(prices.shipping_us_cents),
                                    shipping_international_cents: formatCents(prices.shipping_international_cents),
                                },
                            ),
                        },
                        {
                            label: __('Billy Isaac clothing'),
                            value: 'billyisaac.shop',
                            text: __(
                                'Shop the collection through your sponsor’s link. Members with Books auto-ship can join the clothing opportunity.',
                            ),
                        },
                        {
                            label: __('Annual membership'),
                            value: `${formatCents(prices.lump_sum_cents)} or ${formatCents(instalments)}`,
                            text: __(
                                'Pay once and save, or pay :join_fee_cents to join plus :instalments monthly instalments of :instalment_cents.',
                                {
                                    join_fee_cents: formatCents(prices.join_fee_cents),
                                    instalments: prices.instalments,
                                    instalment_cents: formatCents(prices.instalment_cents),
                                },
                            ),
                        },
                    ].map((card) => (
                        <article key={__(card.label)} className="rounded-xl border bg-white p-6">
                            <p className="text-xs font-semibold tracking-wide text-slate-600 uppercase">{__(card.label)}</p>
                            <p className="mt-2 text-2xl font-bold">{card.value}</p>
                            <p className="mt-2 text-slate-600">{__(card.text)}</p>
                        </article>
                    ))}
                </section>

                <section id="how" className="mx-auto max-w-6xl px-4 pb-16 sm:px-6">
                    <div className="rounded-xl border bg-white p-6 sm:p-8">
                        <h2 className="text-xl font-semibold">{__('How membership works')}</h2>
                        <ol className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                            {steps.map((s, i) => (
                                <li key={__(s.title)}>
                                    <p className="font-semibold">
                                        {i + 1}. {__(s.title)}
                                    </p>
                                    <p className="mt-1 text-slate-600">{__(s.text)}</p>
                                </li>
                            ))}
                        </ol>
                        <Link href="/join" className="bg-primary mt-8 inline-block rounded-md px-6 py-3 font-semibold text-white">
                            {joinLabel}
                        </Link>
                    </div>
                </section>

                <footer className="border-t bg-white">
                    <div className="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-6 text-sm text-slate-600 sm:flex-row sm:justify-between sm:px-6">
                        <p>
                            {__('© Charm Network Global')} ·{' '}
                            <a href="/income-disclosure" className="underline underline-offset-4">
                                {__('Income Disclosure Statement')}
                            </a>{' '}
                            · {__('[Policies & Procedures] · [Privacy] · [Terms]')}
                        </p>
                        <p>{__('Questions? 855-332-4276')}</p>
                    </div>
                </footer>
            </div>
        </>
    );
}
