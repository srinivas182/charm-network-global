import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type ScreenMeta } from '@/types';
import { Head } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';

interface Props {
    area: 'member' | 'admin';
    screen: ScreenMeta;
}

/**
 * Sprint 0 placeholder for screens delivered in later weeks.
 * Shows the screen code from the user-journey documents and when it lands.
 */
export default function ScreenPlaceholder({ area, screen }: Props) {
    const home = area === 'admin' ? { title: 'Super Admin', href: '/admin' } : { title: 'Dashboard', href: '/dashboard' };

    return (
        <AppLayout breadcrumbs={[home, { title: screen.title, href: '#' }]}>
            <Head title={screen.title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{screen.title}</h1>
                    <Badge variant="secondary">Screen {screen.code}</Badge>
                </div>
                <Card className="max-w-2xl">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <CalendarClock className="text-primary size-5" aria-hidden="true" />
                            Arrives in Week {screen.week}
                        </CardTitle>
                        <CardDescription>{screen.purpose}</CardDescription>
                    </CardHeader>
                    <CardContent className="text-muted-foreground text-sm">
                        The full journey for this screen is described in the {area === 'admin' ? 'Super Admin' : 'Distributor'} User Journey document,
                        screen {screen.code}.
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
