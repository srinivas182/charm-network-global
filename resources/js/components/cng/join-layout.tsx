import { BrandWordmark } from '@/components/app-logo-icon';
import LanguageSwitch from '@/components/cng/language-switch';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SponsorSummary } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { type ReactNode } from 'react';

const steps = ['Account', 'Verify phone', 'Annual plan', 'Books & payment', 'Done'];

interface Props {
    step: number; // 1-based
    title: string;
    description?: string;
    sponsor?: SponsorSummary;
    children: ReactNode;
    aside?: ReactNode;
}

/** D1 · Join flow frame: sponsor banner, step bar, one question per screen. */
export default function JoinLayout({ step, title, description, sponsor, children, aside }: Props) {
    return (
        <div className="bg-background min-h-screen">
            <Head title={`Join · ${title}`} />
            <header className="bg-[#231F20] text-white">
                <div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-4 sm:flex-nowrap sm:px-6">
                    <Link href="/" className="flex items-center gap-2 font-semibold">
                        <BrandWordmark tone="light" className="h-10 sm:h-16" />
                    </Link>
                    <LanguageSwitch className="ml-auto text-white [&_button]:text-white/80 [&_button[aria-pressed=true]]:bg-white/15 [&_button[aria-pressed=true]]:text-white [&_svg]:text-white/70" />
                    {sponsor && !sponsor.isRoot && (
                        <p className="basis-full text-sm text-white/80 sm:basis-auto">
                            {__('Sponsor:')} <span className="font-semibold text-white">{sponsor.name}</span> {__('· ID')} {sponsor.id}
                        </p>
                    )}
                </div>
            </header>

            <div className="mx-auto max-w-5xl px-4 py-6 sm:px-6 sm:py-10">
                <ol className="mb-8 flex flex-wrap gap-2" aria-label={__('Join progress')}>
                    {steps.map((label, i) => {
                        const n = i + 1;
                        const state = n < step ? 'done' : n === step ? 'current' : 'todo';
                        return (
                            <li
                                key={label}
                                aria-current={state === 'current' ? 'step' : undefined}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold',
                                    state === 'done' && 'bg-emerald-50 text-emerald-800',
                                    state === 'current' && 'bg-primary text-primary-foreground',
                                    state === 'todo' && 'bg-muted text-muted-foreground',
                                )}
                            >
                                {state === 'done' ? <Check className="size-3.5" aria-hidden="true" /> : <span>{n}</span>}
                                {__(label)}
                            </li>
                        );
                    })}
                </ol>

                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <main className="bg-card rounded-xl border p-5 shadow-xs sm:p-8">
                        <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                        {description && <p className="text-muted-foreground mt-1">{description}</p>}
                        <div className="mt-6">{children}</div>
                    </main>
                    {aside && <aside className="space-y-4">{aside}</aside>}
                </div>
            </div>
        </div>
    );
}
