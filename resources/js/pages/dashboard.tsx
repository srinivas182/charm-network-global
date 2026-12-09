import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

const cards = [
    { label: 'Status', hint: 'Active, dormant or restart window' },
    { label: '30-day cycle', hint: 'Day of cycle and reset date' },
    { label: 'Books auto-ship', hint: 'Next charge and card' },
    { label: 'Clothing rank', hint: 'CP rank and gap to the next' },
];

/** D3 · Dashboard — layout shell in Sprint 0; live data arrives in Weeks 2–3. */
export default function Dashboard() {
    const { auth } = usePage<SharedData>().props;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Welcome back, {auth.user.name}</h1>
                    <Badge variant="secondary">Screen D3</Badge>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((card) => (
                        <Card key={card.label}>
                            <CardHeader className="pb-2">
                                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{card.label}</CardDescription>
                                <CardTitle className="text-muted-foreground text-xl">—</CardTitle>
                            </CardHeader>
                            <CardContent className="text-muted-foreground text-sm">{card.hint}</CardContent>
                        </Card>
                    ))}
                </div>
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Your back office is being built</CardTitle>
                        <CardDescription>
                            Earnings, the 13-day hold, your team and recent commissions appear here as each part goes live during the next five weeks.
                        </CardDescription>
                    </CardHeader>
                </Card>
            </div>
        </AppLayout>
    );
}
