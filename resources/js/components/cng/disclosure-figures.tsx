import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';

export interface DisclosureRow {
    label: string;
    members: number;
    share_bp: number;
    suppressed: boolean;
    earners: number | null;
    earners_bp: number | null;
    total: number | null;
    average: number | null;
    median: number | null;
    p25: number | null;
    p75: number | null;
    min: number | null;
    max: number | null;
    purchases_average: number | null;
    net_median: number | null;
}

export interface DisclosureFigures {
    period: { start: string; end: string };
    population: number;
    include_purchases: boolean;
    min_group: number;
    suppressed: boolean;
    overall: DisclosureRow;
    sections: { key: string; title: string; rows: DisclosureRow[] }[];
}

/** Basis points → "12.3%". */
export function formatBp(bp: number | null): string {
    if (bp === null) {
        return '—';
    }

    return `${Math.trunc(bp / 100)}.${Math.trunc((bp % 100) / 10)}%`;
}

const money = (c: number | null) => (c === null ? '—' : formatCents(c));

/** The figures of an Income Disclosure Statement, shared by the public page and the admin preview. */
export default function DisclosureFiguresView({ figures }: { figures: DisclosureFigures }) {
    const o = figures.overall;

    return (
        <div className="grid gap-6">
            {figures.suppressed ? (
                <p className="rounded-lg border p-4 text-sm">
                    {__('Too few members (:count) to show figures without revealing individual incomes.', { count: figures.population })}
                </p>
            ) : (
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="rounded-xl border p-4">
                        <p className="text-muted-foreground text-xs font-semibold uppercase">{__('Earned any commission')}</p>
                        <p className="mt-1 text-2xl font-bold tabular-nums">{formatBp(o.earners_bp)}</p>
                        <p className="text-muted-foreground text-sm">
                            {__('of :count members', { count: figures.population.toLocaleString('en-US') })}
                        </p>
                    </div>
                    <div className="rounded-xl border p-4">
                        <p className="text-muted-foreground text-xs font-semibold uppercase">{__('Median earnings')}</p>
                        <p className="mt-1 text-2xl font-bold tabular-nums">{money(o.median)}</p>
                        <p className="text-muted-foreground text-sm">{__('Half of members earned this or less')}</p>
                    </div>
                    <div className="rounded-xl border p-4">
                        <p className="text-muted-foreground text-xs font-semibold uppercase">
                            {figures.include_purchases ? __('Median after purchases') : __('Average earnings')}
                        </p>
                        <p className="mt-1 text-2xl font-bold tabular-nums">{money(figures.include_purchases ? o.net_median : o.average)}</p>
                        <p className="text-muted-foreground text-sm">
                            {figures.include_purchases
                                ? __('Commissions minus what the member paid CNG (average paid :amount)', { amount: money(o.purchases_average) })
                                : __('Total commissions divided by all members')}
                        </p>
                    </div>
                </div>
            )}

            {figures.sections.map((section) => (
                <section key={section.key} className="grid gap-2">
                    <h2 className="text-base font-semibold">{__(section.title)}</h2>
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground bg-muted/40 text-left text-xs">
                                <tr>
                                    <th className="px-3 py-2 font-medium">{__('Group')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{__('Members')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{__('% of all')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{__('Earned any')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{__('Median')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{__('Average')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{__('Middle half')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{__('Lowest')}</th>
                                    <th className="px-3 py-2 text-right font-medium">{__('Highest')}</th>
                                    {figures.include_purchases && <th className="px-3 py-2 text-right font-medium">{__('Avg purchases')}</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {section.rows.map((r) => (
                                    <tr key={r.label} className="border-t tabular-nums">
                                        <td className="px-3 py-2">{__(r.label)}</td>
                                        <td className="px-3 py-2 text-right">{r.members.toLocaleString('en-US')}</td>
                                        <td className="px-3 py-2 text-right">{formatBp(r.share_bp)}</td>
                                        <td className="px-3 py-2 text-right">{formatBp(r.earners_bp)}</td>
                                        <td className="px-3 py-2 text-right">{money(r.median)}</td>
                                        <td className="px-3 py-2 text-right">{money(r.average)}</td>
                                        <td className="px-3 py-2 text-right whitespace-nowrap">
                                            {r.suppressed ? '—' : `${money(r.p25)} – ${money(r.p75)}`}
                                        </td>
                                        <td className="px-3 py-2 text-right">{money(r.min)}</td>
                                        <td className="px-3 py-2 text-right">{money(r.max)}</td>
                                        {figures.include_purchases && <td className="px-3 py-2 text-right">{money(r.purchases_average)}</td>}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            ))}

            <p className="text-muted-foreground text-xs">
                {__(
                    'Groups with fewer than :min members are combined with the next group so no one’s income can be identified. “Middle half” is the range from the 25th to the 75th percentile. Earnings are commissions before expenses, less refunds and chargebacks. Every member activated before the end of the period is included, whatever their status now; the company’s own account is not.',
                    { min: figures.min_group },
                )}
            </p>
        </div>
    );
}
