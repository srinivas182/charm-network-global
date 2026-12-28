import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { centsToInput, formatCents, parseDollars } from '@/lib/money';
import { type SharedData } from '@/types';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Play, Rocket, Save, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';

interface Bracket {
    rank: number;
    min_cents: number;
    max_cents: number | null;
    level_cents: number[];
}

interface Settings {
    payable_levels: number;
    books: { price_cents: number; level_cents: number[] };
    clothing: { qualifying_min_cents: number; brackets: Bracket[] };
    deflation: { levels: number[]; bracket_cents: number };
    payouts: { hold_days: number };
    rules: Record<string, string | number | boolean | number[]>;
}

interface Simulation {
    id: number;
    from: string;
    to: string;
    status: 'queued' | 'running' | 'done' | 'failed';
    progress: number;
    by: string | null;
    createdAt: string | null;
    changeCents: number | null;
    ratioBp: number | null;
}

interface Props {
    draft: { id: number; name: string; base: string; published: string | null; settings: Settings; updatedAt: string | null };
    changes: { what: string; from: string; to: string }[];
    simulations: Simulation[];
    periods: Record<'lastMonth' | 'last30' | 'last90', [string, string]>;
    choices: { recipients: string[]; methods: string[] };
    canChange: boolean;
}

const RULE_LABELS: Record<string, string> = {
    roll_up: 'Roll up to the next qualifying upline',
    company: 'CNG keeps it',
    root: 'Treat the downline as under root 3333',
    difference: 'Pay the difference to the new rank',
    full: 'Pay the full new-rank amount again',
    standalone: 'Price each purchase on its own',
};

/** A dollar input that keeps what the person types and reports cents (or null when invalid). */
function Money({
    id,
    label,
    cents,
    onChange,
    disabled,
}: {
    id: string;
    label: string;
    cents: number;
    onChange: (c: number | null) => void;
    disabled?: boolean;
}) {
    const [text, setText] = useState(centsToInput(cents));
    const invalid = parseDollars(text) === null;

    return (
        <div className="grid gap-1">
            <label htmlFor={id} className="text-xs font-medium">
                {label}
            </label>
            <div className="relative">
                <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-2 -translate-y-1/2 text-sm">$</span>
                <Input
                    id={id}
                    inputMode="decimal"
                    className="pl-5 tabular-nums"
                    aria-invalid={invalid}
                    disabled={disabled}
                    value={text}
                    onChange={(e) => {
                        setText(e.target.value);
                        onChange(parseDollars(e.target.value));
                    }}
                />
            </div>
        </div>
    );
}

function simDone(sims: Simulation[], updatedAt: string | null): Simulation | undefined {
    return sims.find((s) => s.status === 'done' && (!updatedAt || (s.createdAt ?? '') >= updatedAt));
}

/** A10 · One plan draft: edit, simulate, publish. */
export default function PlanDraft({ draft, changes, simulations, periods, choices, canChange }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const s = draft.settings;
    const levels = s.payable_levels;
    const editable = canChange && !draft.published;

    const [books, setBooks] = useState<(number | null)[]>(s.books.level_cents);
    const [minimum, setMinimum] = useState<number | null>(s.clothing.qualifying_min_cents);
    const [brackets, setBrackets] = useState<Bracket[]>(s.clothing.brackets);
    const [deflation, setDeflation] = useState<number | null>(s.deflation.bracket_cents);
    const [deflated, setDeflated] = useState<number[]>(s.deflation.levels);
    const [hold, setHold] = useState(String(s.payouts.hold_days));
    const [rules, setRules] = useState(s.rules);
    const [period, setPeriod] = useState<[string, string]>(periods.last30);
    const [publish, setPublish] = useState({ effective_on: '', reason: '', code: '' });

    const valid = useMemo(
        () =>
            books.every((c) => c !== null) &&
            minimum !== null &&
            deflation !== null &&
            /^\d+$/.test(hold) &&
            brackets.every((b) => b.level_cents.every((c) => c >= 0)),
        [books, minimum, deflation, hold, brackets],
    );
    const ready = simDone(simulations, draft.updatedAt);

    const save = () =>
        router.put(
            `/admin/comp-plan/drafts/${draft.id}`,
            {
                books_level_cents: books as number[],
                clothing_qualifying_min_cents: minimum as number,
                brackets,
                deflation_bracket_cents: deflation as number,
                deflation_levels: deflated,
                hold_days: Number(hold),
                rules,
            } as never,
            { preserveScroll: true },
        );

    const setBracket = (i: number, patch: Partial<Bracket>) => setBrackets(brackets.map((b, j) => (j === i ? { ...b, ...patch } : b)));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Plan editor & simulator', href: '/admin/comp-plan/simulator' },
                { title: draft.name, href: `/admin/comp-plan/drafts/${draft.id}` },
            ]}
        >
            <Head title={`Draft · ${draft.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{draft.name}</h1>
                    <Badge variant="secondary">From {draft.base}</Badge>
                    {draft.published ? (
                        <Badge className="bg-emerald-700">Published as {draft.published}</Badge>
                    ) : (
                        <Badge variant="outline">Draft · not live</Badge>
                    )}
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                <InputError message={errors.draft} />

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                    <div className="grid content-start gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Books commissions</CardTitle>
                                <CardDescription>Paid on each Books Package ({formatCents(s.books.price_cents)}), per level.</CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                                {Array.from({ length: levels }, (_, i) => (
                                    <Money
                                        key={i}
                                        id={`books-${i}`}
                                        label={`Level ${i + 1}`}
                                        cents={s.books.level_cents[i]}
                                        disabled={!editable}
                                        onChange={(c) => setBooks(books.map((v, j) => (j === i ? c : v)))}
                                    />
                                ))}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Clothing ranks and commissions</CardTitle>
                                <CardDescription>
                                    A member's own clothing spend in the cycle sets their CP rank; uplines are paid at the lower of the two ranks.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                <div className="max-w-56">
                                    <Money
                                        id="clothing-min"
                                        label="Own clothing needed to qualify (per cycle)"
                                        cents={s.clothing.qualifying_min_cents}
                                        disabled={!editable}
                                        onChange={setMinimum}
                                    />
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <caption className="sr-only">Clothing brackets: spend range and commission per level</caption>
                                        <thead className="text-muted-foreground text-left text-xs">
                                            <tr>
                                                <th scope="col" className="py-1 pr-2 font-medium">
                                                    Rank
                                                </th>
                                                <th scope="col" className="py-1 pr-2 font-medium">
                                                    Spend from
                                                </th>
                                                {Array.from({ length: levels }, (_, i) => (
                                                    <th key={i} scope="col" className="py-1 pr-2 font-medium">
                                                        L{i + 1}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {brackets.map((b, i) => (
                                                <tr key={b.rank} className="border-t">
                                                    <th scope="row" className="py-1.5 pr-2 text-left font-medium">
                                                        CP{b.rank}
                                                    </th>
                                                    <td className="w-28 py-1.5 pr-2">
                                                        <BracketCell
                                                            label={`CP${b.rank} starts at`}
                                                            cents={b.min_cents}
                                                            disabled={!editable || i === 0}
                                                            onChange={(c) => {
                                                                if (c === null) return;
                                                                const next = brackets.map((x, j) =>
                                                                    j === i ? { ...x, min_cents: c } : j === i - 1 ? { ...x, max_cents: c - 1 } : x,
                                                                );
                                                                setBrackets(next);
                                                            }}
                                                        />
                                                        {i === 0 && <span className="sr-only">CP1 start is the qualifying spend</span>}
                                                    </td>
                                                    {b.level_cents.map((c, l) => (
                                                        <td key={l} className="w-24 py-1.5 pr-2">
                                                            <BracketCell
                                                                label={`CP${b.rank} Level ${l + 1}`}
                                                                cents={c}
                                                                disabled={!editable}
                                                                onChange={(v) =>
                                                                    v !== null &&
                                                                    setBracket(i, { level_cents: b.level_cents.map((x, k) => (k === l ? v : x)) })
                                                                }
                                                            />
                                                        </td>
                                                    ))}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    Each rank ends 1 cent before the next one starts; the top rank has no upper limit.
                                </p>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Deflation, hold, and rules</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2">
                                <Money
                                    id="deflation"
                                    label="Deflation bracket (per member per cycle)"
                                    cents={s.deflation.bracket_cents}
                                    disabled={!editable}
                                    onChange={setDeflation}
                                />
                                <fieldset className="grid gap-1">
                                    <legend className="text-xs font-medium">Levels that are deflated</legend>
                                    <div className="flex gap-3">
                                        {Array.from({ length: levels - 1 }, (_, i) => i + 2).map((l) => (
                                            <label key={l} className="flex items-center gap-1 text-sm">
                                                <input
                                                    type="checkbox"
                                                    disabled={!editable}
                                                    checked={deflated.includes(l)}
                                                    onChange={(e) =>
                                                        setDeflated(e.target.checked ? [...deflated, l].sort() : deflated.filter((x) => x !== l))
                                                    }
                                                />
                                                L{l}
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                                <div className="grid gap-1">
                                    <label htmlFor="hold" className="text-xs font-medium">
                                        Hold before release (days)
                                    </label>
                                    <Input
                                        id="hold"
                                        inputMode="numeric"
                                        disabled={!editable}
                                        value={hold}
                                        onChange={(e) => setHold(e.target.value)}
                                    />
                                </div>
                                {(
                                    [
                                        ['books_unqualified_upline', 'Books commission for a dormant upline goes to…', ['roll_up', 'company']],
                                        [
                                            'clothing_unqualified_upline',
                                            'Clothing commission for an unqualified upline goes to…',
                                            ['roll_up', 'company'],
                                        ],
                                        ['forfeited_downline', 'When a position is forfeited, its share goes to…', choices.recipients],
                                        ['clothing_mid_cycle_method', 'Mid-cycle clothing upgrades are paid by…', choices.methods],
                                    ] as const
                                ).map(([key, label, options]) => (
                                    <div key={key} className="grid gap-1">
                                        <label htmlFor={key} className="text-xs font-medium">
                                            {label}
                                        </label>
                                        <select
                                            id={key}
                                            disabled={!editable}
                                            className="border-input min-h-10 rounded-md border bg-transparent px-3 text-sm"
                                            value={String(rules[key])}
                                            onChange={(e) => setRules({ ...rules, [key]: e.target.value })}
                                        >
                                            {options.map((o) => (
                                                <option key={o} value={o}>
                                                    {RULE_LABELS[o] ?? o}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                ))}
                                <label className="flex items-center gap-2 text-sm sm:col-span-2">
                                    <input
                                        type="checkbox"
                                        disabled={!editable}
                                        checked={rules.restart_purchase_pays === true}
                                        onChange={(e) => setRules({ ...rules, restart_purchase_pays: e.target.checked })}
                                    />
                                    A restart purchase (dormant member coming back) pays uplines like any Books purchase
                                </label>
                            </CardContent>
                        </Card>

                        {editable && (
                            <div className="flex flex-wrap items-center gap-3">
                                <Button onClick={save} disabled={!valid}>
                                    <Save className="size-4" /> Save draft
                                </Button>
                                {!valid && <span className="text-sm text-red-700">Check the highlighted amounts.</span>}
                                <Button
                                    variant="ghost"
                                    className="ml-auto text-red-700"
                                    onClick={() =>
                                        confirm('Delete this draft and its simulations?') && router.delete(`/admin/comp-plan/drafts/${draft.id}`)
                                    }
                                >
                                    <Trash2 className="size-4" /> Delete draft
                                </Button>
                            </div>
                        )}
                    </div>

                    <div className="grid content-start gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">What this draft changes</CardTitle>
                                <CardDescription>Compared with {draft.base}. Saved changes only.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                {changes.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">Nothing yet. Change an amount or rule and save.</p>
                                ) : (
                                    <ul className="grid gap-1 text-sm">
                                        {changes.map((c) => (
                                            <li key={c.what} className="flex flex-wrap justify-between gap-2 border-b py-1 last:border-0">
                                                <span className="text-xs font-medium">{c.what}</span>
                                                <span className="tabular-nums">
                                                    <span className="text-muted-foreground line-through">{c.from}</span> → <strong>{c.to}</strong>
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>

                        {canChange && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Run a simulation</CardTitle>
                                    <CardDescription>
                                        Replays every real order in the period through the saved draft. The ledger is never touched.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-3">
                                    <div className="flex flex-wrap gap-2" role="group" aria-label="Period">
                                        {(
                                            [
                                                ['last30', 'Last 30 days'],
                                                ['lastMonth', 'Last month'],
                                                ['last90', 'Last 90 days'],
                                            ] as const
                                        ).map(([k, label]) => (
                                            <Button
                                                key={k}
                                                size="sm"
                                                variant={period[0] === periods[k][0] && period[1] === periods[k][1] ? 'default' : 'outline'}
                                                aria-pressed={period[0] === periods[k][0] && period[1] === periods[k][1]}
                                                onClick={() => setPeriod(periods[k])}
                                            >
                                                {label}
                                            </Button>
                                        ))}
                                    </div>
                                    <div className="grid grid-cols-2 gap-2">
                                        <div className="grid gap-1">
                                            <label htmlFor="from" className="text-xs font-medium">
                                                From
                                            </label>
                                            <Input id="from" type="date" value={period[0]} onChange={(e) => setPeriod([e.target.value, period[1]])} />
                                        </div>
                                        <div className="grid gap-1">
                                            <label htmlFor="to" className="text-xs font-medium">
                                                To
                                            </label>
                                            <Input id="to" type="date" value={period[1]} onChange={(e) => setPeriod([period[0], e.target.value])} />
                                        </div>
                                    </div>
                                    <InputError message={errors.from ?? errors.to} />
                                    <Button
                                        onClick={() =>
                                            router.post(`/admin/comp-plan/drafts/${draft.id}/simulate`, { from: period[0], to: period[1] })
                                        }
                                    >
                                        <Play className="size-4" /> Simulate {formatDate(period[0])} – {formatDate(period[1])}
                                    </Button>
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Simulations</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                {simulations.length === 0 ? (
                                    <p className="text-muted-foreground p-6 text-sm">None yet.</p>
                                ) : (
                                    <ul className="divide-y">
                                        {simulations.map((sim) => (
                                            <li key={sim.id}>
                                                <Link
                                                    href={`/admin/comp-plan/simulations/${sim.id}`}
                                                    className="hover:bg-muted flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm"
                                                >
                                                    <span>
                                                        {formatDate(sim.from)} – {formatDate(sim.to)}
                                                        <span className="text-muted-foreground block text-xs">
                                                            {sim.by} · {formatDateTime(sim.createdAt)}
                                                        </span>
                                                    </span>
                                                    {sim.status === 'done' && sim.changeCents !== null ? (
                                                        <span
                                                            className={
                                                                sim.changeCents < 0 ? 'text-red-700' : sim.changeCents > 0 ? 'text-emerald-700' : ''
                                                            }
                                                        >
                                                            {sim.changeCents > 0 ? '+' : ''}
                                                            {formatCents(sim.changeCents)}
                                                        </span>
                                                    ) : (
                                                        <Badge variant="outline">{sim.status === 'running' ? `${sim.progress}%` : sim.status}</Badge>
                                                    )}
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>

                        {editable && (
                            <Card className={ready ? 'border-emerald-300' : ''}>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Rocket className="size-4" aria-hidden /> Publish as the next plan version
                                    </CardTitle>
                                    <CardDescription>
                                        {ready
                                            ? 'Publishes exactly the values you simulated. It starts at midnight New York time on the day you choose; commissions already earned keep their plan.'
                                            : 'Run a simulation of the draft as it is now first.'}
                                    </CardDescription>
                                </CardHeader>
                                {ready && (
                                    <CardContent className="grid gap-3">
                                        <div className="grid gap-1">
                                            <label htmlFor="effective_on" className="text-xs font-medium">
                                                Starts on
                                            </label>
                                            <Input
                                                id="effective_on"
                                                type="date"
                                                value={publish.effective_on}
                                                onChange={(e) => setPublish({ ...publish, effective_on: e.target.value })}
                                            />
                                        </div>
                                        <div className="grid gap-1">
                                            <label htmlFor="reason" className="text-xs font-medium">
                                                Reason (kept in the audit log)
                                            </label>
                                            <Input
                                                id="reason"
                                                placeholder="e.g. Approved by William on the 12 Jan call"
                                                value={publish.reason}
                                                onChange={(e) => setPublish({ ...publish, reason: e.target.value })}
                                            />
                                        </div>
                                        <SmsConfirm
                                            endpoint="/admin/confirm-code"
                                            code={publish.code}
                                            onCode={(code) => setPublish({ ...publish, code })}
                                            error={errors.code}
                                        />
                                        <InputError message={errors.publish ?? errors.effective_on ?? errors.reason} />
                                        <Button
                                            disabled={publish.code.length !== 6 || publish.reason.trim().length < 5 || publish.effective_on === ''}
                                            onClick={() => router.post(`/admin/comp-plan/drafts/${draft.id}/publish`, publish)}
                                        >
                                            Publish
                                        </Button>
                                    </CardContent>
                                )}
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

function BracketCell({
    label,
    cents,
    onChange,
    disabled,
}: {
    label: string;
    cents: number;
    onChange: (c: number | null) => void;
    disabled?: boolean;
}) {
    const [text, setText] = useState(centsToInput(cents));

    return (
        <Input
            aria-label={label}
            inputMode="decimal"
            className="h-9 px-2 text-right tabular-nums"
            disabled={disabled}
            aria-invalid={parseDollars(text) === null}
            value={text}
            onChange={(e) => {
                setText(e.target.value);
                onChange(parseDollars(e.target.value));
            }}
        />
    );
}
