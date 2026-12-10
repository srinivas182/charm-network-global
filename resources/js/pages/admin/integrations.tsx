import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, router, usePage } from '@inertiajs/react';
import { BookOpen, Check, CheckCircle2, ChevronDown, CircleAlert, Copy, ExternalLink, Info, Link2, PlugZap, RefreshCw, Rocket } from 'lucide-react';
import { useState } from 'react';

type Mode = 'sandbox' | 'live';

interface FieldDef {
    key: string;
    label: string;
    tip: string;
    secret: boolean;
    required: boolean;
    placeholder: string;
    default: string | null;
    options: Record<string, string> | null;
}

interface FieldState {
    saved: boolean;
    hint?: string | null;
    value?: string;
}

interface ModeState {
    fields: Record<string, FieldState>;
    complete: boolean;
    testedAt: string | null;
    testPassed: boolean | null;
    testMessage: string | null;
}

interface ProviderRow {
    provider: string;
    label: string;
    activeMode: Mode;
    liveSince: string | null;
    modes: Record<Mode, ModeState>;
    fieldDefs: FieldDef[];
    guide: {
        intro: string;
        steps: { title: string; body: string[] }[];
        links: { label: string; url: string }[];
        sandbox: string;
        live: string;
    };
    webhooks: { label: string; route: string; note: string; url: string | null }[];
}

interface EventRow {
    id: number;
    provider: string;
    type: string | null;
    status: 'pending' | 'processed' | 'failed';
    attempts: number;
    error: string | null;
    at: string | null;
}

interface ReadinessCheck {
    group: string;
    label: string;
    ok: boolean;
    required: boolean;
    detail: string;
}

interface Props {
    readiness: ReadinessCheck[];
    choices: { cardGateway: 'nmi' | 'stripe'; payoutProvider: 'paymenture' | 'payquicker' };
    providers: ProviderRow[];
    shopifyScript: string;
    canManage: boolean;
    events: EventRow[];
    problems: { printProblems: number; taxFailed: number; failedJobs: number; failedEvents: number };
}

function useCopy() {
    const [copied, setCopied] = useState<string | null>(null);

    return {
        copied,
        copy: async (value: string) => {
            await navigator.clipboard.writeText(value);
            setCopied(value);
            window.setTimeout(() => setCopied(null), 2000);
        },
    };
}

function statusOf(p: ProviderRow): { label: string; tone: string } {
    const active = p.modes[p.activeMode];

    if (p.activeMode === 'live') {
        return { label: 'Live', tone: 'bg-emerald-600 text-white' };
    }
    if (active.complete && active.testPassed) {
        return { label: 'Sandbox connected', tone: 'bg-sky-100 text-sky-900' };
    }
    if (active.complete) {
        return { label: 'Sandbox saved — test it', tone: 'bg-amber-100 text-amber-900' };
    }

    return { label: 'Not set up', tone: 'bg-slate-100 text-slate-700' };
}

/** A15 · Integrations: set up each connection with its guide, test it, go live, and watch recent events. */
export default function Integrations({ readiness, choices, providers, shopifyScript, canManage, events, problems }: Props) {
    const { flash } = usePage<SharedData>().props;
    const failures = problems.printProblems + problems.taxFailed + problems.failedJobs + problems.failedEvents;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Integrations', href: '/admin/integrations' },
            ]}
        >
            <Head title="Integrations" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Integrations</h1>
                    <Badge variant="secondary">A15</Badge>
                </div>
                <p className="text-muted-foreground max-w-3xl text-sm">
                    Every connection uses CNG&apos;s own accounts. Each card has a step-by-step guide showing where to find every key. Start in{' '}
                    <strong>Sandbox</strong>, select <strong>Test connection</strong>, then switch to <strong>Live</strong> when you are ready. Saved
                    secrets are stored encrypted and are never shown again — only their last four characters.
                </p>
                {flash.status && (
                    <p
                        className={cn(
                            'rounded-md border px-3 py-2 text-sm',
                            flash.status.startsWith('Not connected')
                                ? 'border-red-200 bg-red-50 text-red-900'
                                : 'border-emerald-200 bg-emerald-50 text-emerald-900',
                        )}
                    >
                        {flash.status}
                    </p>
                )}

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    {providers.map((p) => {
                        const s = statusOf(p);

                        return (
                            <a
                                key={p.provider}
                                href={`#${p.provider}`}
                                className="bg-card hover:border-foreground/30 rounded-xl border p-3 transition"
                            >
                                <p className="text-sm font-semibold">{p.label}</p>
                                <span className={cn('mt-1 inline-block rounded-full px-2 py-0.5 text-xs font-semibold', s.tone)}>{s.label}</span>
                            </a>
                        );
                    })}
                </div>

                <ReadinessCard checks={readiness} />

                <ChoicesCard choices={choices} providers={providers} canManage={canManage} />

                {failures > 0 && (
                    <Card className="border-amber-300 bg-amber-50">
                        <CardHeader className="gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="text-base text-amber-900">Needs attention</CardTitle>
                                <CardDescription className="text-amber-900/80">
                                    {problems.printProblems} print problem(s) · {problems.taxFailed} tax record(s) not sent · {problems.failedJobs}{' '}
                                    failed background job(s) · {problems.failedEvents} failed update(s). Fix the cause (usually keys), then retry.
                                    Retrying never creates duplicates.
                                </CardDescription>
                            </div>
                            {canManage && (
                                <Button variant="outline" onClick={() => router.post('/admin/integrations/retry', {}, { preserveScroll: true })}>
                                    <RefreshCw className="size-4" /> Retry failed
                                </Button>
                            )}
                        </CardHeader>
                    </Card>
                )}

                {providers.map((p) => (
                    <ProviderCard key={p.provider} p={p} canManage={canManage} shopifyScript={shopifyScript} />
                ))}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Recent updates from providers</CardTitle>
                        <CardDescription>Every incoming update is checked for its signature and processed exactly once.</CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {events.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No updates received yet.</p>
                        ) : (
                            <table className="w-full min-w-[560px] text-sm">
                                <thead className="text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="py-2 font-semibold">Time</th>
                                        <th className="py-2 font-semibold">Source</th>
                                        <th className="py-2 font-semibold">Event</th>
                                        <th className="py-2 font-semibold">Result</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {events.map((e) => (
                                        <tr key={e.id} className="border-t">
                                            <td className="py-2">{formatDateTime(e.at)}</td>
                                            <td className="py-2 capitalize">{e.provider}</td>
                                            <td className="py-2 font-mono text-xs">{e.type ?? '—'}</td>
                                            <td className={cn('py-2', e.status === 'failed' && 'text-red-700')}>
                                                {e.status === 'processed'
                                                    ? 'Processed'
                                                    : e.status === 'failed'
                                                      ? `Failed: ${e.error ?? ''}`
                                                      : 'Waiting'}
                                            </td>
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

function ProviderCard({ p, canManage, shopifyScript }: { p: ProviderRow; canManage: boolean; shopifyScript: string }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [mode, setMode] = useState<Mode>(p.activeMode);
    const [values, setValues] = useState<Record<string, string>>({});
    const [guideOpen, setGuideOpen] = useState(!p.modes[p.activeMode].complete);
    const [switching, setSwitching] = useState(false);
    const [reason, setReason] = useState('');
    const [code, setCode] = useState('');
    const { copied, copy } = useCopy();
    const state = p.modes[mode];
    const status = statusOf(p);
    const changingLiveInUse = mode === 'live' && p.activeMode === 'live';
    const targetMode: Mode = p.activeMode === 'live' ? 'sandbox' : 'live';

    const save = () =>
        router.put(`/admin/integrations/${p.provider}/${mode}`, { values, code }, { preserveScroll: true, onSuccess: () => setValues({}) });

    return (
        <Card id={p.provider} className="scroll-mt-20">
            <CardHeader className="gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <CardTitle className="flex flex-wrap items-center gap-2 text-lg">
                        <PlugZap className="size-5" /> {p.label}
                        <span className={cn('rounded-full px-2 py-0.5 text-xs font-semibold', status.tone)}>{status.label}</span>
                    </CardTitle>
                    <CardDescription className="mt-1 max-w-3xl">{p.guide.intro}</CardDescription>
                </div>
                <div className="bg-muted inline-flex shrink-0 rounded-lg p-1" role="tablist" aria-label="Keys for">
                    {(['sandbox', 'live'] as Mode[]).map((m) => (
                        <button
                            key={m}
                            role="tab"
                            aria-selected={mode === m}
                            onClick={() => {
                                setMode(m);
                                setValues({});
                            }}
                            className={cn(
                                'rounded-md px-3 py-1 text-sm font-medium capitalize',
                                mode === m ? 'bg-background shadow-sm' : 'text-muted-foreground',
                            )}
                        >
                            {m}
                            {p.activeMode === m && <span className="ml-1 text-xs text-emerald-700">• in use</span>}
                        </button>
                    ))}
                </div>
            </CardHeader>

            <CardContent className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div className="grid content-start gap-4">
                    <p className="text-muted-foreground text-xs">{mode === 'sandbox' ? p.guide.sandbox : p.guide.live}</p>
                    {p.fieldDefs.map((f) => {
                        const saved = state.fields[f.key];
                        const id = `${p.provider}-${mode}-${f.key}`;

                        return (
                            <div key={f.key} className="grid gap-1.5">
                                <Label htmlFor={id} className="flex items-center gap-1.5">
                                    {f.label}
                                    {!f.required && <span className="text-muted-foreground text-xs font-normal">(optional)</span>}
                                    {saved?.saved && <Check className="size-3.5 text-emerald-600" aria-label="saved" />}
                                </Label>
                                {f.options ? (
                                    <select
                                        id={id}
                                        disabled={!canManage}
                                        className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                                        value={values[f.key] ?? saved?.value ?? f.default ?? ''}
                                        onChange={(e) => setValues((v) => ({ ...v, [f.key]: e.target.value }))}
                                    >
                                        {Object.entries(f.options).map(([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                ) : f.secret ? (
                                    <PasswordInput
                                        id={id}
                                        autoComplete="off"
                                        disabled={!canManage}
                                        placeholder={saved?.saved ? `Saved ${saved.hint} — leave empty to keep` : f.placeholder}
                                        value={values[f.key] ?? ''}
                                        onChange={(e) => setValues((v) => ({ ...v, [f.key]: e.target.value }))}
                                    />
                                ) : (
                                    <Input
                                        id={id}
                                        autoComplete="off"
                                        disabled={!canManage}
                                        placeholder={f.placeholder}
                                        value={values[f.key] ?? saved?.value ?? ''}
                                        onChange={(e) => setValues((v) => ({ ...v, [f.key]: e.target.value }))}
                                    />
                                )}
                                <p className="text-muted-foreground flex gap-1.5 text-xs">
                                    <Info className="mt-0.5 size-3.5 shrink-0" /> {f.tip}
                                </p>
                                <InputError message={errors[`values.${f.key}`]} />
                            </div>
                        );
                    })}

                    {canManage && (
                        <>
                            {changingLiveInUse && Object.keys(values).length > 0 && (
                                <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />
                            )}
                            <div className="flex flex-wrap gap-2">
                                <Button onClick={save} disabled={Object.keys(values).length === 0}>
                                    Save {mode} keys
                                </Button>
                                <Button
                                    variant="outline"
                                    disabled={!state.complete}
                                    onClick={() => router.post(`/admin/integrations/${p.provider}/${mode}/test`, {}, { preserveScroll: true })}
                                >
                                    <PlugZap className="size-4" /> Test connection
                                </Button>
                            </div>
                        </>
                    )}

                    {state.testedAt && (
                        <p className={cn('flex gap-1.5 text-sm', state.testPassed ? 'text-emerald-700' : 'text-red-700')}>
                            {state.testPassed ? (
                                <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                            ) : (
                                <CircleAlert className="mt-0.5 size-4 shrink-0" />
                            )}
                            <span>
                                {state.testMessage} <span className="text-muted-foreground">({formatDateTime(state.testedAt)})</span>
                            </span>
                        </p>
                    )}

                    {p.webhooks.map((w) => (
                        <div key={w.route} className="grid gap-1.5 rounded-lg border p-3">
                            <p className="flex items-center gap-1.5 text-sm font-medium">
                                <Link2 className="size-4" /> {w.label}
                            </p>
                            <div className="flex gap-2">
                                <code className="bg-muted min-w-0 flex-1 truncate rounded px-2 py-1.5 text-xs">{w.url ?? 'Save the keys first'}</code>
                                {w.url && (
                                    <Button variant="outline" size="sm" onClick={() => copy(w.url ?? '')}>
                                        <Copy className="size-3.5" /> {copied === w.url ? 'Copied' : 'Copy'}
                                    </Button>
                                )}
                            </div>
                            <p className="text-muted-foreground text-xs">{w.note}</p>
                            {canManage && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="justify-self-start"
                                    disabled={!p.modes[p.activeMode].testPassed}
                                    onClick={() => router.post(`/admin/integrations/${p.provider}/webhooks`, {}, { preserveScroll: true })}
                                >
                                    Register webhook{p.provider === 'shopify' ? 's' : ''}
                                </Button>
                            )}
                            <InputError message={errors.webhooks} />
                        </div>
                    ))}

                    {p.provider === 'shopify' && (
                        <div className="grid gap-1.5 rounded-lg border p-3">
                            <p className="text-sm font-medium">Link script for the store theme (step 6)</p>
                            <pre className="bg-muted max-h-40 overflow-auto rounded p-2 text-[11px] leading-snug">{shopifyScript}</pre>
                            <Button variant="outline" size="sm" className="justify-self-start" onClick={() => copy(shopifyScript)}>
                                <Copy className="size-3.5" /> {copied === shopifyScript ? 'Copied' : 'Copy script'}
                            </Button>
                        </div>
                    )}

                    {canManage && (
                        <div className="grid gap-2 rounded-lg border border-dashed p-3">
                            <p className="flex items-center gap-1.5 text-sm font-medium">
                                <Rocket className="size-4" /> {p.activeMode === 'live' ? `Live since ${formatDateTime(p.liveSince)}` : 'Go live'}
                            </p>
                            <p className="text-muted-foreground text-xs">
                                {p.activeMode === 'live'
                                    ? 'Switching back to sandbox stops real charges and real updates for this connection.'
                                    : 'Save the Live keys and pass Test connection on the Live tab first. Going live needs a reason and an SMS code.'}
                            </p>
                            {!switching ? (
                                <Button
                                    size="sm"
                                    variant={p.activeMode === 'live' ? 'outline' : 'default'}
                                    className="justify-self-start"
                                    disabled={p.activeMode !== 'live' && !p.modes.live.testPassed}
                                    onClick={() => setSwitching(true)}
                                >
                                    {p.activeMode === 'live' ? 'Switch to sandbox…' : 'Go live…'}
                                </Button>
                            ) : (
                                <div className="grid gap-2">
                                    <Input
                                        placeholder="Reason (e.g. Launch day, keys checked by William)"
                                        value={reason}
                                        onChange={(e) => setReason(e.target.value)}
                                    />
                                    <InputError message={errors.reason ?? errors.mode} />
                                    <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />
                                    <div className="flex gap-2">
                                        <Button
                                            size="sm"
                                            disabled={code.length !== 6 || reason.trim().length < 5}
                                            onClick={() =>
                                                router.post(
                                                    `/admin/integrations/${p.provider}/mode`,
                                                    { mode: targetMode, reason, code },
                                                    { preserveScroll: true, onSuccess: () => setSwitching(false) },
                                                )
                                            }
                                        >
                                            Confirm: use {targetMode} keys
                                        </Button>
                                        <Button size="sm" variant="ghost" onClick={() => setSwitching(false)}>
                                            Cancel
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </div>
                    )}
                </div>

                <aside className="bg-muted/40 rounded-xl border p-4">
                    <button
                        className="flex w-full items-center justify-between gap-2 text-left"
                        onClick={() => setGuideOpen((o) => !o)}
                        aria-expanded={guideOpen}
                    >
                        <span className="flex items-center gap-2 font-semibold">
                            <BookOpen className="size-4" /> How to get these keys
                        </span>
                        <ChevronDown className={cn('size-4 transition', guideOpen && 'rotate-180')} />
                    </button>
                    {guideOpen && (
                        <>
                            <ol className="mt-4 grid gap-4">
                                {p.guide.steps.map((step, i) => (
                                    <li key={step.title} className="flex gap-3">
                                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-[#0F7B6C] text-xs font-semibold text-white">
                                            {i + 1}
                                        </span>
                                        <div className="grid gap-1">
                                            <p className="text-sm font-semibold">{step.title}</p>
                                            {step.body.map((line) => (
                                                <p key={line} className="text-muted-foreground text-sm">
                                                    {line}
                                                </p>
                                            ))}
                                        </div>
                                    </li>
                                ))}
                            </ol>
                            <div className="mt-4 flex flex-wrap gap-2 border-t pt-3">
                                {p.guide.links.map((l) => (
                                    <a
                                        key={l.url}
                                        href={l.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1 text-sm underline"
                                    >
                                        {l.label} <ExternalLink className="size-3" />
                                    </a>
                                ))}
                            </div>
                        </>
                    )}
                </aside>
            </CardContent>
        </Card>
    );
}

const choiceMeta = {
    card_gateway: {
        title: 'Card payments use',
        note: 'New card payments (joins, Books, a changed card) go to this gateway. Cards already saved keep renewing with the gateway that saved them, and refunds always go back to the original gateway.',
        options: [
            ['nmi', 'NMI (1Merchant)', 'Your merchant account; recommended for live payments.'],
            ['stripe', 'Stripe', 'Optional, mainly for testing.'],
        ],
    },
    payout_provider: {
        title: 'Payouts go through',
        note: 'Members link an account at this provider in their wallet, and payout batches are sent here.',
        options: [
            ['paymenture', 'Paymenture', 'The provider named in the specification.'],
            ['payquicker', 'PayQuicker', 'An alternative payout provider.'],
        ],
    },
} as const;

/** The two "which provider" choices, each confirmed with a reason and an SMS code. */
function ChoicesCard({ choices, providers, canManage }: { choices: Props['choices']; providers: ProviderRow[]; canManage: boolean }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [pending, setPending] = useState<{ what: keyof typeof choiceMeta; value: string } | null>(null);
    const [reason, setReason] = useState('');
    const [code, setCode] = useState('');
    const current = { card_gateway: choices.cardGateway, payout_provider: choices.payoutProvider };
    const ready = (provider: string) => {
        const p = providers.find((x) => x.provider === provider);

        return p ? p.modes[p.activeMode].complete : false;
    };

    return (
        <Card>
            <CardContent className="grid gap-6 pt-6 md:grid-cols-2">
                {(Object.keys(choiceMeta) as (keyof typeof choiceMeta)[]).map((what) => (
                    <div key={what} className="grid content-start gap-2">
                        <p className="font-semibold">{choiceMeta[what].title}</p>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {choiceMeta[what].options.map(([value, label, note]) => {
                                const selected = current[what] === value;

                                return (
                                    <button
                                        key={value}
                                        disabled={!canManage || selected}
                                        onClick={() => {
                                            setPending({ what, value });
                                            setCode('');
                                        }}
                                        className={cn(
                                            'rounded-lg border p-3 text-left text-sm transition',
                                            selected ? 'border-[#0F7B6C] bg-[#0F7B6C]/5 ring-2 ring-[#0F7B6C]/30' : 'hover:border-foreground/30',
                                        )}
                                    >
                                        <span className="flex items-center gap-2 font-medium">
                                            {label}
                                            {selected && <Badge className="bg-[#0F7B6C]">In use</Badge>}
                                        </span>
                                        <span className="text-muted-foreground block text-xs">{note}</span>
                                        {!ready(value) && <span className="mt-1 block text-xs text-amber-700">Keys not saved yet</span>}
                                    </button>
                                );
                            })}
                        </div>
                        <p className="text-muted-foreground text-xs">{choiceMeta[what].note}</p>
                    </div>
                ))}
            </CardContent>
            {pending && (
                <CardContent className="grid gap-3 border-t pt-4 md:grid-cols-2">
                    <div className="grid content-start gap-2">
                        <p className="text-sm font-medium">
                            Switch “{choiceMeta[pending.what].title.toLowerCase()}” to{' '}
                            {choiceMeta[pending.what].options.find((o) => o[0] === pending.value)?.[1]}
                        </p>
                        <Input placeholder="Reason" value={reason} onChange={(e) => setReason(e.target.value)} />
                        <InputError message={errors.value ?? errors.reason} />
                    </div>
                    <div className="grid content-start gap-2">
                        <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />
                        <div className="flex gap-2">
                            <Button
                                disabled={code.length !== 6 || reason.trim().length < 5}
                                onClick={() =>
                                    router.post(
                                        '/admin/integrations/choose',
                                        { what: pending.what, value: pending.value, reason, code },
                                        { preserveScroll: true, onSuccess: () => setPending(null) },
                                    )
                                }
                            >
                                Confirm switch
                            </Button>
                            <Button variant="ghost" onClick={() => setPending(null)}>
                                Cancel
                            </Button>
                        </div>
                    </div>
                </CardContent>
            )}
        </Card>
    );
}

/** Go-live readiness: the same checks as `php artisan cng:go-live-check`. */
function ReadinessCard({ checks }: { checks: ReadinessCheck[] }) {
    const missing = checks.filter((c) => c.required && !c.ok);
    const [open, setOpen] = useState(false);
    const groups = [...new Set(checks.map((c) => c.group))];

    return (
        <Card className={cn(missing.length === 0 ? 'border-emerald-300' : 'border-amber-300')}>
            <CardHeader className="flex flex-row items-center justify-between gap-4">
                <div>
                    <CardTitle className="flex items-center gap-2 text-base">
                        <Rocket className="size-4" /> Go-live readiness
                        {missing.length === 0 ? (
                            <Badge className="bg-emerald-600">Ready</Badge>
                        ) : (
                            <Badge variant="outline">{missing.length} to do</Badge>
                        )}
                    </CardTitle>
                    <CardDescription>
                        Everything that must be true before real members and real money. The same list runs as php artisan cng:go-live-check.
                    </CardDescription>
                </div>
                <Button variant="outline" size="sm" onClick={() => setOpen(!open)}>
                    {open ? 'Hide' : 'Show'} checks <ChevronDown className={cn('size-4 transition', open && 'rotate-180')} />
                </Button>
            </CardHeader>
            {open && (
                <CardContent className="grid gap-4 md:grid-cols-3">
                    {groups.map((g) => (
                        <div key={g} className="grid content-start gap-1.5">
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{g}</p>
                            {checks
                                .filter((c) => c.group === g)
                                .map((c) => (
                                    <div key={c.label} className="flex gap-2 text-sm">
                                        {c.ok ? (
                                            <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                        ) : (
                                            <CircleAlert
                                                className={cn('mt-0.5 size-4 shrink-0', c.required ? 'text-amber-600' : 'text-muted-foreground')}
                                            />
                                        )}
                                        <span>
                                            {c.label}
                                            {!c.required && <span className="text-muted-foreground"> (optional)</span>}
                                            {!c.ok && <span className="text-muted-foreground block text-xs">{c.detail}</span>}
                                        </span>
                                    </div>
                                ))}
                        </div>
                    ))}
                </CardContent>
            )}
        </Card>
    );
}
