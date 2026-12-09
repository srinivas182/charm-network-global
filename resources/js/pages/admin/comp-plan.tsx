import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { type ScreenMeta } from '@/types';
import { Head } from '@inertiajs/react';

interface Bracket {
    rank: number;
    min_cents: number;
    max_cents: number | null;
    level_cents: number[];
}

interface PlanSettings {
    payable_levels: number;
    root_member_id: number;
    books: { price_cents: number; shipping_us_cents: number; shipping_international_cents: number; level_cents: number[] };
    clothing: { qualifying_min_cents: number; brackets: Bracket[] };
    deflation: { levels: number[]; bracket_cents: number };
    cycle: { days: number; restart_window_days: number };
    payouts: { hold_days: number };
}

interface Version {
    id: number;
    version: string;
    status: 'draft' | 'live' | 'retired';
    effective_at: string | null;
    notes: string | null;
    settings: PlanSettings;
}

interface Props {
    screen: ScreenMeta;
    versions: Version[];
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between gap-4 border-b py-2 text-sm last:border-0">
            <span className="text-muted-foreground">{label}</span>
            <span className="text-right font-medium tabular-nums">{value}</span>
        </div>
    );
}

/** A10 · Comp plan settings — read-only view of the live version (editing arrives in Week 4). */
export default function CompPlan({ versions }: Props) {
    const live = versions.find((v) => v.status === 'live') ?? versions[0];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Comp plan settings', href: '/admin/comp-plan' },
            ]}
        >
            <Head title="Comp plan settings" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Comp plan settings</h1>
                    <Badge variant="secondary">Screen A10</Badge>
                    {live && (
                        <Badge>
                            {live.version} · {live.status}
                        </Badge>
                    )}
                </div>

                {!live ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>No plan loaded</CardTitle>
                            <CardDescription>Run the CompPlanSeeder to load plan v30.</CardDescription>
                        </CardHeader>
                    </Card>
                ) : (
                    <div className="grid gap-4 lg:grid-cols-5">
                        <div className="flex flex-col gap-4 lg:col-span-2">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Books Package</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <Row label="Price" value={formatCents(live.settings.books.price_cents)} />
                                    <Row
                                        label="Shipping"
                                        value={`${formatCents(live.settings.books.shipping_us_cents)} US · ${formatCents(live.settings.books.shipping_international_cents)} international`}
                                    />
                                    {live.settings.books.level_cents.map((cents, i) => (
                                        <Row key={i} label={`Level ${i + 1}`} value={formatCents(cents)} />
                                    ))}
                                </CardContent>
                            </Card>
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Cycles, status and deflation</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <Row label="Cycle length" value={`${live.settings.cycle.days} days`} />
                                    <Row label="Dormant restart window" value={`${live.settings.cycle.restart_window_days} days`} />
                                    <Row label="Commission hold" value={`${live.settings.payouts.hold_days} days`} />
                                    <Row
                                        label="Clothing qualification"
                                        value={`Auto-ship + clothing ≥ ${formatCents(live.settings.clothing.qualifying_min_cents)}`}
                                    />
                                    <Row label="Root sponsor" value={`ID ${live.settings.root_member_id}`} />
                                    <Row label="Deflation bracket (Levels 2–5)" value={formatCents(live.settings.deflation.bracket_cents)} />
                                    <Row label="Rate per bracket" value="100% → 50% → 25% → halves again" />
                                </CardContent>
                            </Card>
                        </div>

                        <Card className="lg:col-span-3">
                            <CardHeader>
                                <CardTitle className="text-base">Clothing CP 1–13 payout matrix</CardTitle>
                                <CardDescription>Paid at the lower rank of the upline and the buyer in the same cycle.</CardDescription>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <table className="w-full min-w-[560px] text-sm">
                                    <thead>
                                        <tr className="text-muted-foreground border-b text-left">
                                            <th className="py-2 font-medium">Bracket</th>
                                            <th className="py-2 font-medium">Cycle spend</th>
                                            {Array.from({ length: live.settings.payable_levels }, (_, i) => (
                                                <th key={i} className="py-2 text-right font-medium">
                                                    L{i + 1}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {[...live.settings.clothing.brackets].reverse().map((b) => (
                                            <tr key={b.rank} className="border-b last:border-0">
                                                <td className="py-2 font-medium">CP {b.rank}</td>
                                                <td className="py-2 tabular-nums">
                                                    {formatCents(b.min_cents)}
                                                    {b.max_cents === null ? ' +' : `–${formatCents(b.max_cents)}`}
                                                </td>
                                                {b.level_cents.map((c, i) => (
                                                    <td key={i} className="py-2 text-right tabular-nums">
                                                        {formatCents(c)}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
