import CommissionLineRow from '@/components/cng/commission-line';
import DeflationMeterBar from '@/components/cng/deflation-meter';
import Pager, { type Paginated } from '@/components/cng/pager';
import StatementDownload from '@/components/cng/statement-download';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { type CommissionLine, type DeflationMeter, formatDate } from '@/types/commerce';
import { Head, router } from '@inertiajs/react';

interface Props {
    entries: Paginated<CommissionLine>;
    statementMonths: string[];
    filter: string;
    cycleOnly: boolean;
    cycle: { number: number; startsOn: string; resetsOn: string } | null;
    totals: { level1Cents: number; level25GrossCents: number; level25NetCents: number };
    missed: number;
    deflation: DeflationMeter;
}

const filters = [
    ['all', 'All'],
    ['books', 'Books'],
    ['clothing', 'Clothing'],
    ['skipped', 'Not paid'],
    ['reversal', 'Reversed'],
    ['fee', 'Membership fee'],
] as const;

/** D9 · Commission history. */
export default function Commissions({ entries, filter, cycleOnly, cycle, totals, missed, deflation, statementMonths }: Props) {
    const go = (params: Record<string, string | boolean>) =>
        router.get('/commissions', { filter, cycle: cycleOnly, ...params }, { preserveState: true, preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: __('Commission history'), href: '/commissions' }]}>
            <Head title={__('Commission history')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Commission history')}</h1>
                    <StatementDownload months={statementMonths} />
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">{__('Level 1 this cycle')}</CardDescription>
                            <CardTitle className="text-xl">{formatCents(totals.level1Cents)}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-sm">{__('Never deflated.')}</CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">{__('Levels 2–5 this cycle')}</CardDescription>
                            <CardTitle className="text-xl">{formatCents(totals.level25NetCents)}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-sm">
                            {formatCents(totals.level25GrossCents)} {__('before deflation')}
                            {cycle && __(' · cycle :number resets :date', { number: cycle.number, date: formatDate(cycle.resetsOn) })}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">{__('Deflation')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <DeflationMeterBar meter={deflation} />
                        </CardContent>
                    </Card>
                </div>

                {missed > 0 && (
                    <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        {missed} {__('commission')}
                        {missed === 1 ? ' was' : 's were'}{' '}
                        {__(
                            'not paid to you because you were dormant or not qualified at the time. Use the “Not paid” filter to see them; staying active (and on auto-ship for clothing) keeps every level paying you.',
                        )}
                    </p>
                )}

                <Card>
                    <CardHeader className="gap-3">
                        <CardTitle className="text-base">{__('Every line, explained')}</CardTitle>
                        <div className="flex flex-wrap gap-2">
                            {filters.map(([value, label]) => (
                                <Button
                                    key={value}
                                    size="sm"
                                    variant={filter === value ? 'default' : 'outline'}
                                    onClick={() => go({ filter: value })}
                                >
                                    {__(label)}
                                </Button>
                            ))}
                            <label className="ml-auto flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={cycleOnly} onChange={(e) => go({ cycle: e.target.checked })} />{' '}
                                {__('This cycle only')}
                            </label>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {entries.data.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{__('No commissions match.')}</p>
                        ) : (
                            <ul className="divide-y">
                                {entries.data.map((line) => (
                                    <CommissionLineRow key={line.id} line={line} />
                                ))}
                            </ul>
                        )}
                        <Pager page={entries} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
