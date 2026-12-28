import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';

export interface DisclosureSummary {
    id: number;
    label: string;
    start: string;
    end: string;
    status: 'draft' | 'published' | 'superseded';
    version: string | null;
    population: number;
    includePurchases: boolean;
    builtAt: string;
    publishedAt: string | null;
}

export function DisclosureStatus({ status }: { status: DisclosureSummary['status'] }) {
    return <Badge className={status === 'published' ? 'bg-emerald-700' : status === 'draft' ? 'bg-amber-700' : 'bg-slate-500'}>{status}</Badge>;
}

/** A18 · Income Disclosure Statements. */
export default function IncomeDisclosures({
    disclosures,
    current,
    defaults,
}: {
    disclosures: DisclosureSummary[];
    current: string | null;
    defaults: { label: string; start: string; end: string };
}) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ ...defaults, include_purchases: true });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Income disclosure', href: '/admin/income-disclosure' },
            ]}
        >
            <Head title="Income disclosure" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Income Disclosure Statement</h1>
                    <Badge variant="secondary">Screen A18</Badge>
                    <a
                        href="/income-disclosure"
                        target="_blank"
                        rel="noreferrer"
                        className="ml-auto inline-flex items-center gap-1 text-sm underline underline-offset-4"
                    >
                        Public page {current ? `(${current})` : '(nothing published yet)'} <ExternalLink className="size-3.5" aria-hidden />
                    </a>
                </div>
                <p className="text-muted-foreground max-w-3xl text-sm">
                    Built from the commission records, never typed in. Every member counts, including those who earned nothing. Small groups are
                    combined so no one&apos;s income can be worked out. Publishing freezes the figures; new members must confirm they have read it
                    before joining.
                </p>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Build a draft</CardTitle>
                        <CardDescription>Dates are New York business days, start and end included.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            className="grid gap-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post('/admin/income-disclosure');
                            }}
                        >
                            <div className="grid gap-1">
                                <label htmlFor="label" className="text-xs font-medium">
                                    Name
                                </label>
                                <Input id="label" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} />
                                <InputError message={form.errors.label} />
                            </div>
                            <div className="grid gap-1">
                                <label htmlFor="start" className="text-xs font-medium">
                                    From
                                </label>
                                <Input id="start" type="date" value={form.data.start} onChange={(e) => form.setData('start', e.target.value)} />
                                <InputError message={form.errors.start} />
                            </div>
                            <div className="grid gap-1">
                                <label htmlFor="end" className="text-xs font-medium">
                                    To
                                </label>
                                <Input id="end" type="date" value={form.data.end} onChange={(e) => form.setData('end', e.target.value)} />
                                <InputError message={form.errors.end} />
                            </div>
                            <Button type="submit" disabled={form.processing}>
                                Build from the ledger
                            </Button>
                            <label className="flex items-center gap-2 text-sm sm:col-span-4">
                                <input
                                    type="checkbox"
                                    checked={form.data.include_purchases}
                                    onChange={(e) => form.setData('include_purchases', e.target.checked)}
                                />
                                Show what members paid CNG (Books Package, membership, shipping, and tax) next to their earnings
                            </label>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Statements</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        {disclosures.length === 0 ? (
                            <p className="text-muted-foreground p-6 text-sm">No statements yet.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground border-y text-left text-xs">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Statement</th>
                                        <th className="px-4 py-2 font-medium">Period</th>
                                        <th className="px-4 py-2 text-right font-medium">Members</th>
                                        <th className="px-4 py-2 font-medium">Built</th>
                                        <th className="px-4 py-2 font-medium">Published</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {disclosures.map((d) => (
                                        <tr key={d.id} className="border-b last:border-0">
                                            <td className="px-4 py-3">
                                                <Link
                                                    href={`/admin/income-disclosure/${d.id}`}
                                                    className="font-medium underline-offset-4 hover:underline"
                                                >
                                                    {d.label} {d.version && `· ${d.version}`}
                                                </Link>{' '}
                                                <DisclosureStatus status={d.status} />
                                            </td>
                                            <td className="px-4 py-3">
                                                {formatDate(d.start)} – {formatDate(d.end)}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums">{d.population.toLocaleString('en-US')}</td>
                                            <td className="px-4 py-3">{formatDateTime(d.builtAt)}</td>
                                            <td className="px-4 py-3">{d.publishedAt ? formatDateTime(d.publishedAt) : '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
