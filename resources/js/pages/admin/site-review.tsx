import SiteRenderer from '@/components/cng/site/site-renderer';
import { type SiteProps } from '@/components/cng/site/types';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Check, ExternalLink, PowerOff, Undo2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    site: {
        id: number;
        memberId: number;
        name: string;
        status: string;
        firstTime: boolean;
        newPhoto: boolean;
        flags: { field: string; category: string; phrase: string; label: string }[];
        reviewNote: string | null;
        customTexts: { place: string; text: string }[];
        reviewer: string | null;
        link: string;
    };
    draft: SiteProps;
    hasLive: boolean;
}

/** A19 · Review one member website. */
export default function SiteReview({ site, draft, hasLive }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [reason, setReason] = useState('');
    // Back to the tab the reviewer came from (test observation: it always reset to "Waiting for review").
    const from = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('from');
    const back = from ? `/admin/sites?status=${from}` : '/admin/sites';
    const act = (action: 'approve' | 'changes' | 'unpublish') => router.post(`/admin/sites/${site.id}/decide`, { action, reason, from });
    const ready = reason.trim().length >= 5;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Member websites', href: back },
                { title: site.name, href: `/admin/sites/${site.id}` },
            ]}
        >
            <Head title={`Website · ${site.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <Link href={back} className="text-muted-foreground hover:text-foreground inline-flex w-fit items-center gap-1 text-sm">
                    <ArrowLeft className="size-4" /> Back to Member websites
                </Link>
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        <Link href={`/admin/members/${site.memberId}`} className="underline-offset-4 hover:underline">
                            {site.name} #{site.memberId}
                        </Link>
                    </h1>
                    <Badge variant="outline">{site.status.replace('_', ' ')}</Badge>
                    {hasLive && (
                        <a
                            href={site.link}
                            target="_blank"
                            rel="noreferrer"
                            className="ml-auto inline-flex items-center gap-1 text-sm underline underline-offset-4"
                        >
                            Live website <ExternalLink className="size-3.5" aria-hidden />
                        </a>
                    )}
                </div>
                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="overflow-hidden rounded-xl border">
                        <div className="bg-muted text-muted-foreground px-3 py-1.5 text-xs">Proposed version</div>
                        <div className="max-h-[calc(100vh-12rem)] overflow-y-auto">
                            <SiteRenderer {...draft} />
                        </div>
                    </div>
                    <div className="grid content-start gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">What to check</CardTitle>
                                <CardDescription>
                                    Approve if it talks about the products and the member&apos;s own story, with no promises of income, results or
                                    lifestyle.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-2 text-sm">
                                {site.firstTime && <p>• First website for this member</p>}
                                {site.newPhoto && <p>• New photo: check it is a real, appropriate photo of the member</p>}
                                {site.customTexts.length > 0 && (
                                    <div className="grid gap-1">
                                        <p className="font-medium">• Wording the member wrote themselves (not from the approved messages):</p>
                                        {site.customTexts.map((c) => (
                                            <div key={c.place} className="rounded-md border border-amber-300 bg-amber-50 p-2 text-amber-950">
                                                <span className="text-xs font-semibold uppercase">{c.place}</span>
                                                <p className="whitespace-pre-line">{c.text}</p>
                                            </div>
                                        ))}
                                        <p className="text-muted-foreground text-xs">
                                            Approving makes this exact wording approved for this member’s website.
                                        </p>
                                    </div>
                                )}
                                {site.flags.length === 0 ? (
                                    <p className="text-emerald-700">• The checker found no risky wording</p>
                                ) : (
                                    <ul className="grid gap-1">
                                        {site.flags.map((f, i) => (
                                            <li key={i} className="flex gap-2 rounded-md bg-amber-50 p-2 text-amber-950">
                                                <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden />
                                                <span>
                                                    “{f.phrase}” · {f.label} <span className="text-amber-800">({f.field.replace('.', ' → ')})</span>
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Decision</CardTitle>
                                {site.reviewNote && (
                                    <CardDescription>
                                        Last note{site.reviewer ? ` by ${site.reviewer}` : ''}: {site.reviewNote}
                                    </CardDescription>
                                )}
                            </CardHeader>
                            <CardContent className="grid gap-2">
                                <Input
                                    aria-label="Reason or note to the member"
                                    placeholder="Reason / note to the member"
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                />
                                <InputError message={errors.reason} />
                                {site.status === 'in_review' && (
                                    <>
                                        <Button disabled={!ready} onClick={() => act('approve')}>
                                            <Check className="size-4" /> Approve and publish
                                        </Button>
                                        <Button variant="outline" disabled={!ready} onClick={() => act('changes')}>
                                            <Undo2 className="size-4" /> Ask for changes
                                        </Button>
                                    </>
                                )}
                                {hasLive && site.status !== 'unpublished' && (
                                    <Button variant="destructive" disabled={!ready} onClick={() => act('unpublish')}>
                                        <PowerOff className="size-4" /> Take the live website offline
                                    </Button>
                                )}
                                <p className="text-muted-foreground text-xs">The member gets your note as an alert.</p>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
