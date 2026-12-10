import AppLogoIcon from '@/components/app-logo-icon';
import DisclosureFiguresView, { type DisclosureFigures } from '@/components/cng/disclosure-figures';
import { __ } from '@/lib/i18n';
import { formatDate } from '@/types/commerce';
import { Head, Link } from '@inertiajs/react';
import { Download } from 'lucide-react';

interface Props {
    statement: {
        version: string;
        label: string;
        start: string;
        end: string;
        publishedAt: string | null;
        text: string;
        figures: DisclosureFigures;
    } | null;
    isCurrent: boolean;
    earlier: { version: string; label: string }[];
}

/** Public Income Disclosure Statement, linked from the join flow, landing pages and share tools. */
export default function IncomeDisclosurePage({ statement, isCurrent, earlier }: Props) {
    return (
        <>
            <Head title={__('Income Disclosure Statement')} />
            <div className="min-h-screen bg-[#F4F5F7] text-[#15171C]">
                <header className="bg-[#15171C] text-white">
                    <div className="mx-auto flex max-w-5xl items-center gap-3 px-4 py-4">
                        <Link href="/" className="flex items-center gap-2 font-semibold">
                            <AppLogoIcon className="size-7 fill-current" /> Charm Network Global
                        </Link>
                    </div>
                </header>
                <main className="mx-auto grid max-w-5xl gap-6 px-4 py-8">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="mr-auto">
                            <h1 className="text-3xl font-bold tracking-tight">{__('Income Disclosure Statement')}</h1>
                            {statement && (
                                <p className="text-muted-foreground mt-1">
                                    {statement.label} · {formatDate(statement.start)} – {formatDate(statement.end)} · {statement.version}
                                    {!isCurrent && (
                                        <span className="ml-2 rounded bg-amber-100 px-2 py-0.5 text-xs text-amber-900">{__('Earlier version')}</span>
                                    )}
                                </p>
                            )}
                        </div>
                        {statement && (
                            <a
                                href={`/income-disclosure/${statement.version}/pdf`}
                                className="inline-flex items-center gap-2 rounded-md border bg-white px-3 py-2 text-sm font-medium"
                            >
                                <Download className="size-4" aria-hidden /> {__('Download PDF')}
                            </a>
                        )}
                    </div>

                    {statement === null ? (
                        <p className="rounded-xl border bg-white p-6">
                            {__('The first Income Disclosure Statement will be published after CNG’s first full year.')}
                        </p>
                    ) : (
                        <>
                            <div className="rounded-xl border bg-white p-5 text-sm leading-relaxed whitespace-pre-line">{statement.text}</div>
                            <div className="rounded-xl border bg-white p-5">
                                <DisclosureFiguresView figures={statement.figures} />
                            </div>
                        </>
                    )}

                    {earlier.length > 1 && (
                        <nav aria-label={__('Other versions')} className="text-sm">
                            <span className="text-muted-foreground">{__('Other versions:')}</span>{' '}
                            {earlier
                                .filter((e) => e.version !== statement?.version)
                                .map((e) => (
                                    <Link key={e.version} href={`/income-disclosure/${e.version}`} className="mr-3 underline underline-offset-4">
                                        {e.label} ({e.version})
                                    </Link>
                                ))}
                        </nav>
                    )}
                </main>
            </div>
        </>
    );
}
