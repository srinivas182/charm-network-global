import { BrandWordmark } from '@/components/app-logo-icon';
import LanguageSwitch from '@/components/cng/language-switch';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { type SiteChromeProps } from './types';

/** Header, footer and page frame of the public website (A26 content). */
export default function SiteChrome({
    menus,
    sponsor,
    shopUrl,
    children,
    preview = false,
}: SiteChromeProps & { children: ReactNode; preview?: boolean }) {
    const { auth } = usePage<SharedData>().props;
    const [open, setOpen] = useState(false);
    const [scrolled, setScrolled] = useState(false);
    const joinLabel = sponsor.isRoot ? __('Join now') : __('Join with :name', { name: sponsor.name.split(' ')[0] });
    const year = new Date().getFullYear();

    useEffect(() => {
        const onScroll = () => setScrolled(window.scrollY > 8);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    const links = [...menus.header, ...(menus.blog ? [{ label: __('Blog'), url: '/blog' }] : [])];

    return (
        <div className="min-h-screen bg-white text-[#231F20]">
            {preview && (
                <div className="sticky top-0 z-50 bg-amber-400 px-4 py-2 text-center text-sm font-semibold text-amber-950">
                    {__('Preview — visitors do not see this version until you publish it.')}
                </div>
            )}
            {!sponsor.isRoot && sponsor.viaLink && (
                <div className="bg-[#990000] px-4 py-2 text-center text-sm text-white">
                    {__('You are visiting with')} <strong>{sponsor.name}</strong> {__('· ID')} {sponsor.id}
                </div>
            )}
            <header
                className={cn(
                    'sticky z-40 border-b transition-colors',
                    preview ? 'top-9' : 'top-0',
                    scrolled ? 'border-black/10 bg-white/95 backdrop-blur' : 'border-transparent bg-white',
                )}
            >
                <div className="mx-auto flex h-16 max-w-7xl items-center gap-6 px-4 sm:h-20 sm:px-6 lg:px-8">
                    <Link href="/" className="shrink-0" aria-label="Charm Network Global">
                        <BrandWordmark className="h-10 sm:h-12" />
                    </Link>
                    <nav aria-label={__('Main')} className="hidden flex-1 items-center justify-center gap-1 lg:flex">
                        {links.map((l) => (
                            <Link
                                key={l.url}
                                href={l.url}
                                className="rounded-md px-3 py-2 text-[15px] font-medium text-[#231F20]/75 hover:bg-black/5 hover:text-[#231F20]"
                            >
                                {l.label}
                            </Link>
                        ))}
                        <a
                            href={shopUrl}
                            rel="noopener"
                            className="rounded-md px-3 py-2 text-[15px] font-medium text-[#231F20]/75 hover:bg-black/5 hover:text-[#231F20]"
                        >
                            {__('Clothing')}
                        </a>
                    </nav>
                    <div className="ml-auto flex items-center gap-2 lg:ml-0">
                        <LanguageSwitch className="hidden md:flex" />
                        {auth.user ? (
                            <Link
                                href={auth.isAdmin && !auth.member ? '/admin' : '/dashboard'}
                                className="hidden rounded-md px-3 py-2 text-sm font-semibold hover:bg-black/5 sm:inline-block"
                            >
                                {__('Back office')}
                            </Link>
                        ) : (
                            <Link href="/login" className="hidden rounded-md px-3 py-2 text-sm font-semibold hover:bg-black/5 sm:inline-block">
                                {__('Sign in')}
                            </Link>
                        )}
                        <Link
                            href="/join"
                            className="rounded-md bg-[#990000] px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[#7d0000]"
                        >
                            {joinLabel}
                        </Link>
                        <button
                            type="button"
                            className="grid size-10 place-items-center rounded-md hover:bg-black/5 lg:hidden"
                            aria-expanded={open}
                            aria-controls="site-menu"
                            onClick={() => setOpen((o) => !o)}
                        >
                            {open ? <X className="size-5" /> : <Menu className="size-5" />}
                            <span className="sr-only">{__('Menu')}</span>
                        </button>
                    </div>
                </div>
                {open && (
                    <nav id="site-menu" aria-label={__('Main')} className="border-t bg-white px-4 pt-2 pb-5 lg:hidden">
                        {links.map((l) => (
                            <Link key={l.url} href={l.url} className="block rounded-md px-3 py-3 text-base font-medium hover:bg-black/5">
                                {l.label}
                            </Link>
                        ))}
                        <a href={shopUrl} rel="noopener" className="block rounded-md px-3 py-3 text-base font-medium hover:bg-black/5">
                            {__('Clothing')}
                        </a>
                        <Link
                            href={auth.user ? '/dashboard' : '/login'}
                            className="block rounded-md px-3 py-3 text-base font-medium hover:bg-black/5"
                        >
                            {auth.user ? __('Back office') : __('Sign in')}
                        </Link>
                        <LanguageSwitch className="mt-3 px-1" />
                    </nav>
                )}
            </header>

            <main id="main-content">{children}</main>

            <footer className="bg-[#231F20] text-white">
                <div className="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-[1.4fr_1fr_1fr_1fr] lg:px-8">
                    <div>
                        <BrandWordmark tone="light" className="h-12" />
                        <p className="mt-4 max-w-xs text-sm leading-relaxed text-white/65">
                            {__('The Billy Isaac books and clothing collection, shared by independent distributors.')}
                        </p>
                    </div>
                    <FooterColumn
                        title={__('Explore')}
                        links={[
                            ...menus.header,
                            ...(menus.blog ? [{ label: __('Blog'), url: '/blog' }] : []),
                            { label: __('Clothing'), url: shopUrl },
                        ]}
                    />
                    <FooterColumn
                        title={__('Members')}
                        links={[
                            { label: __('Join'), url: '/join' },
                            { label: __('Sign in'), url: '/login' },
                            { label: __('Income Disclosure Statement'), url: '/income-disclosure' },
                            ...menus.footer,
                        ]}
                    />
                    <FooterColumn title={__('Legal')} links={menus.legal} />
                </div>
                <div className="border-t border-white/10">
                    <div className="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-6 text-xs text-white/50 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                        <p>
                            © {year} Charm Network Global. {__('All rights reserved.')}
                        </p>
                        <p>{__('Results vary. Read the Income Disclosure Statement before joining.')}</p>
                    </div>
                </div>
            </footer>
        </div>
    );
}

function FooterColumn({ title, links }: { title: string; links: { label: string; url: string }[] }) {
    if (links.length === 0) return null;
    return (
        <div>
            <p className="text-xs font-semibold tracking-[0.18em] text-white/45 uppercase">{title}</p>
            <ul className="mt-4 space-y-2.5">
                {links.map((l) => (
                    <li key={l.url + l.label}>
                        {l.url.startsWith('http') ? (
                            <a href={l.url} rel="noopener" className="text-sm text-white/80 hover:text-white">
                                {l.label}
                            </a>
                        ) : (
                            <Link href={l.url} className="text-sm text-white/80 hover:text-white">
                                {l.label}
                            </Link>
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}
