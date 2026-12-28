import BadgeIcon from '@/components/cng/badge-icon';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { formatDate } from '@/types/commerce';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    badges: { key: string; label: string; description: string; total: number; recent: number }[];
    settings: { company_wall: boolean };
    optedIn: number;
    wall: { name: string; label: string; icon: string; earnedAt: string }[];
}

const ICON: Record<string, string> = {
    first_books: 'book',
    autoship_3: 'repeat',
    autoship_6: 'repeat',
    autoship_12: 'trophy',
    first_retail: 'heart',
    website_live: 'globe',
    mentor_3: 'hands',
    academy: 'award',
};

/** A21 · Recognition. */
export default function AdminRecognition({ badges, settings, optedIn, wall }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [on, setOn] = useState(settings.company_wall);
    const [reason, setReason] = useState('');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Recognition', href: '/admin/recognition' },
            ]}
        >
            <Head title="Recognition" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Recognition</h1>
                    <Badge variant="secondary">Screen A21</Badge>
                </div>
                <p className="text-muted-foreground max-w-3xl text-sm">
                    Badges reward buying and keeping the product, learning, serving retail customers, and helping new people. None is about income,
                    rank, or recruiting numbers, and no celebration ever shows money (FTC guidance on earnings representations).
                </p>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {badges.map((b) => (
                        <Card key={b.key}>
                            <CardContent className="flex items-start gap-3 pt-6">
                                <BadgeIcon icon={ICON[b.key] ?? 'award'} />
                                <div>
                                    <p className="font-semibold">{b.label}</p>
                                    <p className="text-muted-foreground text-xs">{b.description}</p>
                                    <p className="mt-2 text-sm tabular-nums">
                                        {b.total} earned · {b.recent} in 30 days
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Company wall</CardTitle>
                            <CardDescription>
                                A company-wide feed of badges from members who choose to appear (first name and last initial only). {optedIn} members
                                have opted in. TO BE CONFIRMED by CNG; off by default. CP ranks are never shown.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            <label className="flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={on} onChange={(e) => setOn(e.target.checked)} /> Show the company wall to members
                            </label>
                            <Input
                                aria-label="Reason for the change"
                                placeholder="Reason (kept in the audit log)"
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                            />
                            <InputError message={errors.reason} />
                            <Button
                                className="w-fit"
                                variant="outline"
                                disabled={reason.trim().length < 5}
                                onClick={() => router.put('/admin/recognition', { company_wall: on, reason }, { preserveScroll: true })}
                            >
                                Save
                            </Button>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">On the wall now</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {wall.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{settings.company_wall ? 'Nothing yet.' : 'The wall is off.'}</p>
                            ) : (
                                <ul className="grid gap-2 text-sm">
                                    {wall.map((w, i) => (
                                        <li key={i} className="flex items-center gap-2">
                                            <BadgeIcon icon={w.icon} className="size-8 ring-2" />
                                            <span className="font-medium">{w.name}</span> · {w.label} ·{' '}
                                            <span className="text-muted-foreground">{formatDate(w.earnedAt)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
