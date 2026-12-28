import { BrandWordmark } from '@/components/app-logo-icon';
import LanguageSwitch from '@/components/cng/language-switch';
import { __, useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { Globe2, ShieldCheck, Wallet } from 'lucide-react';
import { type ReactNode } from 'react';

interface Props {
    children: ReactNode;
    title?: string;
    description?: string;
}

const points = [
    { icon: ShieldCheck, title: 'Two-step sign-in', text: 'A code on your phone protects every account.' },
    { icon: Wallet, title: 'Real-time commissions', text: 'See every sale, rank, and payout the moment it happens.' },
    { icon: Globe2, title: 'English and Español', text: 'Your whole team works in the language they prefer.' },
];

/**
 * Sign-in, password and two-step screens: brand panel on the left (large screens),
 * a calm single-column form on the right; on phones the brand shrinks to a header band.
 */
export default function AuthBrandLayout({ children, title = '', description = '' }: Props) {
    const t = useT();
    const year = new Date().getFullYear();

    return (
        <div className="bg-background grid min-h-svh lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <aside className="relative hidden overflow-hidden bg-[#231F20] p-10 text-white lg:flex lg:flex-col lg:justify-between xl:p-14">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_50%_at_15%_10%,rgba(153,0,0,0.55),transparent_70%),radial-gradient(45%_40%_at_90%_95%,rgba(153,0,0,0.35),transparent_70%)]"
                />
                <img
                    src="/brand/seal-512.png"
                    alt=""
                    aria-hidden="true"
                    className="pointer-events-none absolute -right-24 -bottom-24 w-[420px] opacity-[0.07] select-none"
                />

                <Link href={route('home')} className="relative w-fit">
                    <BrandWordmark tone="light" className="h-14 xl:h-16" />
                    <span className="sr-only">Charm Network Global</span>
                </Link>

                <div className="relative max-w-md">
                    <p className="text-xs font-semibold tracking-[0.2em] text-[#ff8a8a] uppercase">{__('Distributor back office')}</p>
                    <h2 className="mt-4 text-3xl leading-tight font-semibold tracking-tight xl:text-4xl">
                        {__('Your business, your team, and your earnings, in one place.')}
                    </h2>
                    <ul className="mt-10 space-y-6">
                        {points.map(({ icon: Icon, title: heading, text }) => (
                            <li key={heading} className="flex gap-4">
                                <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-white/10 ring-1 ring-white/15">
                                    <Icon className="size-5 text-white" aria-hidden="true" />
                                </span>
                                <span>
                                    <span className="block font-medium">{__(heading)}</span>
                                    <span className="block text-sm text-white/70">{__(text)}</span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="relative text-xs text-white/50">© {year} Charm Network Global</p>
            </aside>

            <div className="relative flex min-h-svh flex-col">
                <div aria-hidden="true" className="h-1 bg-gradient-to-r from-[#990000] via-[#c21a1a] to-[#231F20] lg:hidden" />
                <header className="flex items-center justify-between gap-4 px-5 py-4 sm:px-8">
                    <Link href={route('home')} className="lg:invisible">
                        <BrandWordmark className="h-10 dark:hidden" />
                        <BrandWordmark tone="light" className="hidden h-10 dark:block" />
                        <span className="sr-only">Charm Network Global</span>
                    </Link>
                    <LanguageSwitch />
                </header>

                <main className="flex flex-1 items-start justify-center px-5 pt-4 pb-12 sm:items-center sm:px-8">
                    <div className="w-full max-w-[420px]">
                        <h1 className="text-2xl font-semibold tracking-tight sm:text-[1.75rem]">{t(title)}</h1>
                        {description && <p className="text-muted-foreground mt-2 text-sm leading-relaxed sm:text-base">{t(description)}</p>}
                        <div className="mt-8">{children}</div>
                    </div>
                </main>

                <footer className="text-muted-foreground px-5 pb-6 text-center text-xs sm:px-8 lg:hidden">© {year} Charm Network Global</footer>
            </div>
        </div>
    );
}
