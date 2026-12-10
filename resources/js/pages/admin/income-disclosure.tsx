import DisclosureFiguresView, { type DisclosureFigures } from '@/components/cng/disclosure-figures';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { DisclosureStatus, type DisclosureSummary } from './income-disclosures';

interface Props {
    disclosure: DisclosureSummary & { figures: DisclosureFigures; text: string; needsCounsel: boolean; publishedBy: string | null };
}

/** A18 · One statement: preview the figures, set the wording, rebuild and publish. */
export default function IncomeDisclosureScreen({ disclosure: d }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [text, setText] = useState(d.text);
    const [textReason, setTextReason] = useState('');
    const [reason, setReason] = useState('');
    const draft = d.status === 'draft';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Income disclosure', href: '/admin/income-disclosure' },
                { title: d.version ?? `Draft ${d.label}`, href: `/admin/income-disclosure/${d.id}` },
            ]}
        >
            <Head title={`Income disclosure ${d.label}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {d.label} {d.version && `· ${d.version}`}
                    </h1>
                    <DisclosureStatus status={d.status} />
                    <span className="text-muted-foreground text-sm">
                        {formatDate(d.start)} – {formatDate(d.end)} · built {formatDateTime(d.builtAt)}
                        {d.publishedAt && ` · published ${formatDateTime(d.publishedAt)} by ${d.publishedBy ?? 'staff'}`}
                    </span>
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="grid gap-4">
                    {draft ? (
                        <div className="grid gap-4 lg:grid-cols-2">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Wording</CardTitle>
                                    <CardDescription>Counsel&apos;s approved text goes here.</CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-2">
                                    {d.needsCounsel && (
                                        <p className="flex gap-2 rounded-md border border-amber-300 bg-amber-50 p-2 text-xs text-amber-900">
                                            <AlertTriangle className="size-4 shrink-0" aria-hidden /> Replace “[TO BE CONFIRMED by counsel]” with the
                                            approved wording. Publishing is blocked until then.
                                        </p>
                                    )}
                                    <label htmlFor="text" className="sr-only">
                                        Statement text
                                    </label>
                                    <textarea
                                        id="text"
                                        rows={7}
                                        className="rounded-md border p-2 text-sm"
                                        value={text}
                                        onChange={(e) => setText(e.target.value)}
                                    />
                                    <InputError message={errors.text} />
                                    <Input
                                        aria-label="Reason for the change"
                                        placeholder="Reason (e.g. Wording approved by counsel on …)"
                                        value={textReason}
                                        onChange={(e) => setTextReason(e.target.value)}
                                    />
                                    <InputError message={errors.reason} />
                                    <Button
                                        variant="outline"
                                        disabled={textReason.trim().length < 5 || text === d.text}
                                        onClick={() =>
                                            router.put(
                                                `/admin/income-disclosure/${d.id}`,
                                                { text, reason: textReason },
                                                { preserveScroll: true, onSuccess: () => setTextReason('') },
                                            )
                                        }
                                    >
                                        Save wording
                                    </Button>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Publish</CardTitle>
                                    <CardDescription>
                                        Freezes these figures as a new version. New members confirm this version when they join; earlier versions stay
                                        online.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-2">
                                    <Button
                                        variant="outline"
                                        onClick={() => router.post(`/admin/income-disclosure/${d.id}/rebuild`, {}, { preserveScroll: true })}
                                    >
                                        <RefreshCw className="size-4" /> Rebuild from the ledger
                                    </Button>
                                    <Input
                                        aria-label="Reason for publishing"
                                        placeholder="Reason (e.g. Annual statement approved by …)"
                                        value={reason}
                                        onChange={(e) => setReason(e.target.value)}
                                    />
                                    <InputError message={errors.publish} />
                                    <Button
                                        disabled={reason.trim().length < 5 || d.needsCounsel}
                                        onClick={() => router.post(`/admin/income-disclosure/${d.id}/publish`, { reason }, { preserveScroll: true })}
                                    >
                                        Publish
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        className="text-destructive"
                                        onClick={() => router.delete(`/admin/income-disclosure/${d.id}`)}
                                    >
                                        Delete draft
                                    </Button>
                                </CardContent>
                            </Card>
                        </div>
                    ) : (
                        <Card className="content-start">
                            <CardHeader>
                                <CardTitle className="text-base">Published</CardTitle>
                                <CardDescription>
                                    Published statements cannot change. Build a new draft to correct one; this version stays online.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-2 text-sm">
                                <a className="underline underline-offset-4" href={`/income-disclosure/${d.version}`} target="_blank" rel="noreferrer">
                                    Open the public page
                                </a>
                                <a className="underline underline-offset-4" href={`/income-disclosure/${d.version}/pdf`}>
                                    Download the PDF
                                </a>
                            </CardContent>
                        </Card>
                    )}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Preview</CardTitle>
                            <CardDescription>Exactly what the public page and PDF will show.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            <div className="bg-muted/30 rounded-lg border p-4 text-sm whitespace-pre-line">{d.text}</div>
                            <DisclosureFiguresView figures={d.figures} />
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
