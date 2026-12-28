import BadgeIcon from '@/components/cng/badge-icon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDate } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, PartyPopper } from 'lucide-react';

interface Earned {
    badge: string;
    label: string;
    icon: string;
    description: string;
    earnedAt: string;
}

interface Props {
    tab: 'mine' | 'team' | 'wall';
    mine: Earned[];
    all: Record<string, { label: string; icon: string; description: string }>;
    team: (Earned & { memberId: number; name: string; level: number; mine: boolean })[];
    wall: (Earned & { name: string })[] | null;
    wallEnabled: boolean;
    showOnWall: boolean;
    show: string | null;
    notedToday: number[];
}

/** D19 · Celebrations: badges for healthy activity. No money, ranks or recruiting counts, ever. */
export default function Celebrations({ tab, mine, all, team, wall, wallEnabled, showOnWall, show, notedToday = [] }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const noted = new Set(notedToday);
    const earned = new Set(mine.map((b) => (b.badge.startsWith('academy:') ? 'academy' : b.badge)));
    const tabs = [['team', __('My team')], ['mine', __('My badges')], ...(wallEnabled ? [['wall', __('Company wall')]] : [])] as const;

    return (
        <AppLayout breadcrumbs={[{ title: __('Celebrations'), href: '/celebrations' }]}>
            <Head title={__('Celebrations')} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Celebrations')}</h1>
                    <span className="text-muted-foreground text-sm">
                        {__('Badges for buying, learning, serving customers, and helping others. Never for income.')}
                    </span>
                    <nav aria-label={__('Celebration sections')} className="ml-auto flex gap-1 rounded-lg border p-1">
                        {tabs.map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/celebrations?tab=${key}`}
                                aria-current={tab === key ? 'page' : undefined}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm',
                                    tab === key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted',
                                )}
                            >
                                {label}
                            </Link>
                        ))}
                    </nav>
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                {errors.congrats && <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">{errors.congrats}</p>}

                {tab === 'team' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('In your team')}</CardTitle>
                            <CardDescription>{__('The last 60 days, for you and up to 5 levels of your team.')}</CardDescription>
                            <div className="flex flex-wrap gap-2 pt-2">
                                {(
                                    [
                                        [null, __('All')],
                                        ['learning', __('Learning')],
                                        ['loyal', __('Loyal customers')],
                                        ['customers', __('Customers & websites')],
                                        ['new', __('New members')],
                                    ] as const
                                ).map(([key, label]) => (
                                    <Button
                                        key={label}
                                        size="sm"
                                        variant={show === key ? 'default' : 'outline'}
                                        aria-pressed={show === key}
                                        onClick={() =>
                                            router.get('/celebrations', key ? { tab: 'team', show: key } : { tab: 'team' }, { preserveScroll: true })
                                        }
                                    >
                                        {label}
                                    </Button>
                                ))}
                            </div>
                        </CardHeader>
                        <CardContent>
                            {team.length === 0 ? (
                                <p className="text-muted-foreground flex items-center gap-2 text-sm">
                                    <PartyPopper className="size-4" aria-hidden />{' '}
                                    {__('No celebrations yet. They appear here as your team earns badges.')}
                                </p>
                            ) : (
                                <ul className="grid gap-3">
                                    {team.map((c, i) => (
                                        <li key={i} className="flex items-center gap-3 rounded-lg border p-3">
                                            <BadgeIcon icon={c.icon} />
                                            <div className="mr-auto">
                                                <p className="text-sm">
                                                    <span className="font-semibold">{c.mine ? __('You') : c.name}</span> · {c.label}
                                                </p>
                                                <p className="text-muted-foreground text-xs">
                                                    {formatDate(c.earnedAt)}
                                                    {!c.mine && ` · ${__('Level :level', { level: c.level })}`}
                                                </p>
                                            </div>
                                            {!c.mine && noted.has(c.memberId) && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled
                                                    title={__('You can send this person another note after 24 hours.')}
                                                >
                                                    <Check className="size-4" /> {__('Note sent')}
                                                </Button>
                                            )}
                                            {!c.mine && !noted.has(c.memberId) && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => router.post(`/celebrations/${c.memberId}/congrats`, {}, { preserveScroll: true })}
                                                >
                                                    <PartyPopper className="size-4" /> {__('Congratulate')}
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                )}

                {tab === 'mine' && (
                    <>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            {Object.entries(all).map(([key, b]) => {
                                const got = mine.filter((m) => (m.badge.startsWith('academy:') ? 'academy' : m.badge) === key);
                                return (
                                    <Card key={key} className={cn(!earned.has(key) && 'opacity-70')}>
                                        <CardContent className="flex items-start gap-3 pt-6">
                                            <BadgeIcon icon={b.icon} muted={!earned.has(key)} />
                                            <div>
                                                <p className="font-semibold">{b.label}</p>
                                                <p className="text-muted-foreground text-sm">{b.description}</p>
                                                {got.map((g) => (
                                                    <Badge key={g.badge} className="mt-2 mr-1 bg-emerald-700">
                                                        {key === 'academy' ? g.label : __('Earned :date', { date: formatDate(g.earnedAt) })}
                                                    </Badge>
                                                ))}
                                            </div>
                                        </CardContent>
                                    </Card>
                                );
                            })}
                        </div>
                        {wallEnabled && (
                            <Card>
                                <CardContent className="flex flex-wrap items-center gap-3 pt-6">
                                    <div className="mr-auto">
                                        <p className="font-semibold">{__('Company wall')}</p>
                                        <p className="text-muted-foreground text-sm">
                                            {__('Show my new badges on the company wall, with my first name and last initial only.')}
                                        </p>
                                    </div>
                                    <Button
                                        variant={showOnWall ? 'outline' : 'default'}
                                        onClick={() => router.put('/celebrations/wall', { show: !showOnWall }, { preserveScroll: true })}
                                    >
                                        {showOnWall ? __('Stop showing me') : __('Show me on the wall')}
                                    </Button>
                                </CardContent>
                            </Card>
                        )}
                    </>
                )}

                {tab === 'wall' && wall && (
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {wall.length === 0 && <p className="text-muted-foreground text-sm">{__('Nothing on the wall yet.')}</p>}
                        {wall.map((w, i) => (
                            <Card key={i}>
                                <CardContent className="flex items-center gap-3 pt-6">
                                    <BadgeIcon icon={w.icon} />
                                    <div>
                                        <p className="font-semibold">{w.name}</p>
                                        <p className="text-sm">{w.label}</p>
                                        <p className="text-muted-foreground text-xs">{formatDate(w.earnedAt)}</p>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
