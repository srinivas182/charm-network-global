import CommissionLineRow from '@/components/cng/commission-line';
import Pager, { type Paginated } from '@/components/cng/pager';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { type CommissionLine } from '@/types/commerce';
import { Head, router } from '@inertiajs/react';
import { Download, Search, X } from 'lucide-react';
import { useState } from 'react';

interface Filters {
    member?: string;
    ref?: string;
    kind?: string;
    from?: string;
    to?: string;
}

interface Props {
    entries: Paginated<CommissionLine>;
    filters: Filters;
    totals: { count: number; grossCents: number; netCents: number };
}

/** A6 · Commission ledger (append-only; read-only here). */
export default function Ledger({ entries, filters, totals }: Props) {
    const [f, setF] = useState<Filters>(filters);
    const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v)) as Record<string, string>;
    const set = (k: keyof Filters) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => setF((x) => ({ ...x, [k]: e.target.value }));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Commission ledger', href: '/admin/ledger' },
            ]}
        >
            <Head title="Commission ledger" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Commission ledger</h1>
                    <Badge variant="secondary">A6</Badge>
                </div>
                <p className="text-muted-foreground max-w-3xl text-sm">
                    Every line is permanent. Corrections are new reversing lines, never edits. Each line stores the rule that decided it and the plan
                    version in force.
                </p>

                <Card>
                    <CardHeader>
                        <form
                            className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-[repeat(5,minmax(0,1fr))_auto]"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.get('/admin/ledger', params, { preserveState: true });
                            }}
                        >
                            <div className="grid min-w-0 gap-1.5">
                                <Label htmlFor="member">Member ID (earner or buyer)</Label>
                                <Input id="member" inputMode="numeric" value={f.member ?? ''} onChange={set('member')} />
                            </div>
                            <div className="grid min-w-0 gap-1.5">
                                <Label htmlFor="ref">Order</Label>
                                <Input id="ref" placeholder="CNG-… or #1042" value={f.ref ?? ''} onChange={set('ref')} />
                            </div>
                            <div className="grid min-w-0 gap-1.5">
                                <Label htmlFor="kind">Type</Label>
                                <select
                                    id="kind"
                                    className="border-input bg-background h-9 w-full min-w-0 rounded-md border px-3 text-sm"
                                    value={f.kind ?? ''}
                                    onChange={set('kind')}
                                >
                                    <option value="">All</option>
                                    <option value="books">Books</option>
                                    <option value="clothing">Clothing</option>
                                    <option value="skipped">Not paid (compression)</option>
                                    <option value="reversal">Reversal</option>
                                    <option value="fee">Annual fee taken from commissions</option>
                                </select>
                            </div>
                            <div className="grid min-w-0 gap-1.5">
                                <Label htmlFor="from">From</Label>
                                <Input id="from" className="min-w-0" type="date" value={f.from ?? ''} onChange={set('from')} />
                            </div>
                            <div className="grid min-w-0 gap-1.5">
                                <Label htmlFor="to">To</Label>
                                <Input id="to" className="min-w-0" type="date" value={f.to ?? ''} onChange={set('to')} />
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit">
                                    <Search className="size-4" /> Search
                                </Button>
                                {Object.values(f).some((v) => v) && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setF({});
                                            router.get('/admin/ledger', {}, { preserveState: false });
                                        }}
                                    >
                                        <X className="size-4" /> Clear
                                    </Button>
                                )}
                                <Button asChild variant="outline">
                                    <a href={`/admin/ledger/export?${new URLSearchParams(params).toString()}`}>
                                        <Download className="size-4" /> CSV
                                    </a>
                                </Button>
                            </div>
                        </form>
                    </CardHeader>
                    <CardContent>
                        <div className="bg-muted/50 mb-3 flex flex-wrap gap-6 rounded-lg px-4 py-3 text-sm">
                            <span>
                                <span className="text-muted-foreground">Lines</span> <strong>{totals.count}</strong>
                            </span>
                            <span>
                                <span className="text-muted-foreground">Before deflation</span>{' '}
                                <strong className="tabular-nums">{formatCents(totals.grossCents)}</strong>
                            </span>
                            <span>
                                <span className="text-muted-foreground">Net to wallets</span>{' '}
                                <strong className="tabular-nums">{formatCents(totals.netCents)}</strong>
                            </span>
                        </div>
                        <CardTitle className="sr-only">Lines</CardTitle>
                        <CardDescription className="mb-1">Select a line for the full explanation.</CardDescription>
                        {entries.data.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No lines match.</p>
                        ) : (
                            <ul className="divide-y">
                                {entries.data.map((line) => (
                                    <CommissionLineRow key={line.id} line={line} showMember />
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
