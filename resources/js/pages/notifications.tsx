import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { formatDateTime } from '@/types/commerce';
import { Head, Link } from '@inertiajs/react';
import { Bell, Settings2 } from 'lucide-react';

interface Props {
    items: { id: string; type: string; title: string; body: string; url: string; read: boolean; at: string | null }[];
}

/** Alerts: everything the platform told you, newest first (the last 50). */
export default function Notifications({ items }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Alerts', href: '/notifications' }]}>
            <Head title="Alerts" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Alerts</h1>
                        <p className="text-muted-foreground text-sm">Commissions, your team, payouts and your cycle.</p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href="/security#alerts">
                            <Settings2 className="size-4" /> Choose how you get alerts
                        </Link>
                    </Button>
                </div>
                <Card>
                    <CardHeader className="sr-only">
                        <CardTitle>Your alerts</CardTitle>
                        <CardDescription>Newest first</CardDescription>
                    </CardHeader>
                    <CardContent className="p-0">
                        {items.length === 0 ? (
                            <div className="text-muted-foreground grid justify-items-center gap-2 p-10 text-sm">
                                <Bell className="size-6" aria-hidden />
                                No alerts yet.
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {items.map((n) => (
                                    <li key={n.id}>
                                        <Link href={n.url} className={cn('hover:bg-muted flex gap-3 px-4 py-3', !n.read && 'bg-emerald-50/60')}>
                                            <span
                                                className={cn('mt-2 size-2 shrink-0 rounded-full', n.read ? 'bg-transparent' : 'bg-[#0F7B6C]')}
                                                aria-hidden
                                            />
                                            <span className="grid flex-1 gap-0.5">
                                                <span className="font-medium">
                                                    {n.title}
                                                    {!n.read && <span className="sr-only"> (new)</span>}
                                                </span>
                                                <span className="text-muted-foreground text-sm">{n.body}</span>
                                                <span className="text-muted-foreground text-xs">{formatDateTime(n.at)}</span>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
