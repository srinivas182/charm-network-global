import { VIZ } from '@/components/cng/charts/theme';
import StatusBadge from '@/components/cng/status-badge';
import TeamOrgChart, { Avatar, LEVEL_COLOR } from '@/components/cng/team-org-chart';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { getJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type MemberNode, type MemberStatus } from '@/types';
import { formatDate } from '@/types/commerce';
import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    ChevronRight,
    Crosshair,
    LifeBuoy,
    ListTree,
    MessageSquareHeart,
    MousePointerClick,
    Rows3,
    Search,
    ShoppingBag,
    UserPlus,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';

interface Props {
    me: MemberNode;
    levels: Record<string, Partial<Record<MemberStatus, number>>>;
    children: MemberNode[];
    list: { level: number; needsHelp: boolean; q: string; items: MemberNode[]; page: number; lastPage: number; total: number };
    summary: { size: number; newThisMonth: number; active: number; volumeCents: number };
}

/** D5 · My team — tree on desktop, list grouped by level on phones, with a "needs help" filter. */
export default function Team({ me, levels, children, list, summary }: Props) {
    // Sprint 27 · /team?view=list opens the downline list directly (dashboard and menu links).
    const [view, setView] = useState<'tree' | 'list'>(() =>
        typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('view') === 'list' ? 'list' : 'tree',
    );
    const [selected, setSelected] = useState<(MemberNode & { teamSize?: number; path?: { id: number; name: string }[] }) | null>(null);
    const [focus, setFocus] = useState<number[]>([]);
    const [query, setQuery] = useState(list.q);
    const [find, setFind] = useState('');
    const [found, setFound] = useState<MemberNode[] | null>(null);

    // Search the whole team (5 levels) from the tree view.
    useEffect(() => {
        if (find.trim().length < 2) {
            setFound(null);
            return;
        }
        const timer = window.setTimeout(async () => {
            const data = await getJson<{ results: MemberNode[] }>(`/team/search?q=${encodeURIComponent(find.trim())}`);
            setFound(data.results);
        }, 250);

        return () => window.clearTimeout(timer);
    }, [find]);

    const select = async (node: MemberNode) => {
        if (node.id === me.id) {
            setSelected(null);
            return null;
        }
        const data = await getJson<{ member: MemberNode; teamSize: number; path: { id: number; name: string }[] }>(`/team/${node.id}`);
        setSelected({ ...data.member, teamSize: data.teamSize, path: data.path });
        return data.path;
    };

    const visit = (params: Partial<{ level: number; needs_help: number; q: string; page: number }>) =>
        router.get(
            '/team',
            { level: list.level, needs_help: list.needsHelp ? 1 : 0, q: list.q, ...params },
            { preserveState: true, preserveScroll: true, only: ['list'] },
        );

    const total = (lvl: string) => Object.values(levels[lvl] ?? {}).reduce((a, b) => a + (b ?? 0), 0);

    return (
        <AppLayout breadcrumbs={[{ title: __('Genealogy tree'), href: '/team' }]}>
            <Head title={__('Genealogy tree')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">{__('Genealogy tree')}</h1>
                        <Badge variant="secondary">{__('Screen D5')}</Badge>
                    </div>
                    <div className="inline-flex rounded-lg border p-1" role="group" aria-label={__('View')}>
                        <Button
                            size="sm"
                            variant={view === 'tree' ? 'default' : 'ghost'}
                            onClick={() => setView('tree')}
                            aria-pressed={view === 'tree'}
                        >
                            <ListTree className="size-4" /> {__('Tree')}
                        </Button>
                        <Button
                            size="sm"
                            variant={view === 'list' ? 'default' : 'ghost'}
                            onClick={() => setView('list')}
                            aria-pressed={view === 'list'}
                        >
                            <Rows3 className="size-4" /> {__('List')}
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {(
                        [
                            [Users, __('Team size'), String(summary.size), __('5 levels below you'), VIZ.team],
                            [UserPlus, __('New this month'), String(summary.newThisMonth), __('joined since the 1st'), VIZ.books],
                            [
                                Activity,
                                __('Active'),
                                String(summary.active),
                                __(':percent% of your team', { percent: summary.size === 0 ? 0 : Math.round((summary.active / summary.size) * 100) }),
                                VIZ.active,
                            ],
                            [
                                ShoppingBag,
                                __('Team volume this month'),
                                formatCents(summary.volumeCents),
                                __('Books and clothing purchases'),
                                VIZ.clothing,
                            ],
                        ] as const
                    ).map(([Icon, label, value, hint, color]) => (
                        <div key={label} className="bg-card flex items-start gap-3 rounded-2xl border p-2.5 shadow-xs sm:p-3.5">
                            <span className="hidden size-10 shrink-0 place-items-center rounded-xl text-white sm:grid" style={{ background: color }}>
                                <Icon className="size-5" aria-hidden />
                            </span>
                            <span className="min-w-0">
                                <span className="text-muted-foreground block text-xs font-semibold tracking-wide uppercase">{label}</span>
                                <span className="block text-xl font-bold tabular-nums sm:text-2xl">{value}</span>
                                <span className="text-muted-foreground hidden text-xs sm:block">{hint}</span>
                            </span>
                        </div>
                    ))}
                </div>

                <div className={cn('grid-cols-2 gap-3 sm:grid sm:grid-cols-5', view === 'tree' ? 'hidden' : 'grid')}>
                    {[1, 2, 3, 4, 5].map((lvl) => (
                        <button
                            key={lvl}
                            type="button"
                            onClick={() => {
                                setView('list');
                                visit({ level: lvl, page: 1 });
                            }}
                            style={{ borderTop: `4px solid ${LEVEL_COLOR[lvl]}` }}
                            className={cn(
                                'bg-card hover:border-primary/50 rounded-xl border p-3 text-left transition-colors',
                                view === 'list' && list.level === lvl && 'border-primary ring-primary/20 ring-2',
                            )}
                        >
                            <span className="text-muted-foreground block text-xs font-semibold tracking-wide uppercase">
                                {__('Level')} {lvl}
                            </span>
                            <span className="block text-2xl font-bold tabular-nums">{total(String(lvl))}</span>
                            <span className="text-muted-foreground block text-xs">
                                {levels[lvl]?.active ?? 0} {__('active ·')} {levels[lvl]?.dormant ?? 0} {__('dormant')}
                            </span>
                        </button>
                    ))}
                </div>

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
                    <Card>
                        {view === 'tree' ? (
                            <CardContent className="grid gap-3 pt-6">
                                {children.length === 0 ? (
                                    <EmptyTeam />
                                ) : (
                                    <>
                                        <div className="relative max-w-md">
                                            <Search className="text-muted-foreground absolute top-2.5 left-3 size-4" aria-hidden="true" />
                                            <Input
                                                aria-label={__('Find someone in your team')}
                                                placeholder={__('Find someone in your team')}
                                                className="pl-9"
                                                value={find}
                                                onChange={(e) => setFind(e.target.value)}
                                            />
                                            {found !== null && (
                                                <ul className="bg-popover absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-md border p-1 shadow-lg">
                                                    {found.length === 0 ? (
                                                        <li className="text-muted-foreground px-2 py-2 text-sm">{__('Nobody found.')}</li>
                                                    ) : (
                                                        found.map((m) => (
                                                            <li key={m.id}>
                                                                <button
                                                                    type="button"
                                                                    className="hover:bg-muted flex w-full items-center gap-2 rounded px-2 py-1.5 text-left text-sm"
                                                                    onClick={async () => {
                                                                        setFind('');
                                                                        const path = await select(m);
                                                                        if (path) setFocus(path.map((p) => p.id));
                                                                    }}
                                                                >
                                                                    <span className="font-medium">{m.name}</span>
                                                                    <span className="text-muted-foreground text-xs">
                                                                        {__('ID')} {m.id} · L{m.depth}
                                                                    </span>
                                                                </button>
                                                            </li>
                                                        ))
                                                    )}
                                                </ul>
                                            )}
                                        </div>
                                        <TeamOrgChart
                                            root={me}
                                            initialChildren={children}
                                            maxDepth={5}
                                            selectedId={selected?.id}
                                            onSelect={select}
                                            focusPath={focus}
                                        />
                                    </>
                                )}
                            </CardContent>
                        ) : (
                            <>
                                <CardHeader className="gap-3">
                                    <CardTitle className="text-base">
                                        {list.needsHelp
                                            ? __('Level :level · :count dormant members', { level: list.level, count: list.total })
                                            : list.total === 1
                                              ? __('Level :level · 1 member', { level: list.level })
                                              : __('Level :level · :count members', { level: list.level, count: list.total })}
                                    </CardTitle>
                                    {list.needsHelp && (
                                        <p className="text-muted-foreground text-sm">
                                            {__(
                                                'Needs help shows members who have not been active this cycle, so you can reach out. Questions members send to CNG support go to the support team, not to you.',
                                            )}
                                        </p>
                                    )}
                                    <div className="flex flex-col gap-2 sm:flex-row">
                                        <form
                                            className="relative flex-1"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                visit({ q: query, page: 1 });
                                            }}
                                        >
                                            <Search className="text-muted-foreground absolute top-2.5 left-3 size-4" aria-hidden="true" />
                                            <Input
                                                aria-label={__('Search by name or ID')}
                                                placeholder={__('Search by name or ID')}
                                                className="pr-9 pl-9"
                                                value={query}
                                                onChange={(e) => setQuery(e.target.value)}
                                            />
                                            {(query !== '' || list.q !== '') && (
                                                <button
                                                    type="button"
                                                    aria-label={__('Clear search')}
                                                    title={__('Clear search')}
                                                    onClick={() => {
                                                        setQuery('');
                                                        visit({ q: '', page: 1 });
                                                    }}
                                                    className="text-muted-foreground hover:text-foreground absolute top-1.5 right-1.5 rounded-md p-1"
                                                >
                                                    <X className="size-4" aria-hidden="true" />
                                                </button>
                                            )}
                                        </form>
                                        <Button
                                            variant={list.needsHelp ? 'default' : 'outline'}
                                            onClick={() => visit({ needs_help: list.needsHelp ? 0 : 1, page: 1 })}
                                            aria-pressed={list.needsHelp}
                                        >
                                            <LifeBuoy className="size-4" /> {__('Needs help')}
                                        </Button>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    {list.items.length === 0 ? (
                                        <p className="text-muted-foreground py-6 text-center text-sm">{__('No members here yet.')}</p>
                                    ) : (
                                        <ul className="divide-y">
                                            {list.items.map((m) => (
                                                <li key={m.id}>
                                                    <button
                                                        type="button"
                                                        onClick={() => select(m)}
                                                        className="hover:bg-muted/60 flex w-full items-center gap-3 rounded-md px-2 py-3 text-left"
                                                    >
                                                        <Avatar node={m} size="sm" />
                                                        <span className="min-w-0 flex-1">
                                                            <span className="block truncate font-medium">{m.name}</span>
                                                            <span className="text-muted-foreground block text-xs">
                                                                {__('ID')} {m.id} {__('· joined')} {m.joinedAt}
                                                            </span>
                                                            <StatusBadge status={m.status} className="mt-1 sm:hidden" />
                                                        </span>
                                                        <StatusBadge status={m.status} className="hidden sm:inline-flex" />
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {list.lastPage > 1 && (
                                        <div className="mt-4 flex items-center justify-between text-sm">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={list.page <= 1}
                                                onClick={() => visit({ page: list.page - 1 })}
                                            >
                                                {__('Previous')}
                                            </Button>
                                            <span>
                                                {__('Page')} {list.page} {__('of')} {list.lastPage}
                                            </span>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={list.page >= list.lastPage}
                                                onClick={() => visit({ page: list.page + 1 })}
                                            >
                                                {__('Next')}
                                            </Button>
                                        </div>
                                    )}
                                </CardContent>
                            </>
                        )}
                    </Card>

                    <Card className="h-fit overflow-hidden lg:sticky lg:top-4">
                        {selected ? (
                            <>
                                <div
                                    className="h-16"
                                    style={{ background: `linear-gradient(135deg, ${LEVEL_COLOR[selected.depth ?? 1]}, #5c0000)` }}
                                />
                                <CardHeader className="-mt-12 items-center pb-2 text-center">
                                    <Avatar node={selected} size="lg" className="ring-offset-card" />
                                    <CardTitle className="mt-2 text-lg">{selected.name}</CardTitle>
                                    <div className="flex flex-wrap justify-center gap-1.5">
                                        <StatusBadge status={selected.status} />
                                        <span
                                            className="rounded-full px-2 py-0.5 text-xs font-bold text-white"
                                            style={{ background: LEVEL_COLOR[selected.depth ?? 1] }}
                                        >
                                            {__('Level')} {selected.depth}
                                        </span>
                                        {selected.rank ? (
                                            <span className="rounded-full bg-amber-400 px-2 py-0.5 text-xs font-bold text-amber-950">
                                                CP{selected.rank}
                                            </span>
                                        ) : null}
                                    </div>
                                </CardHeader>
                                <CardContent className="grid gap-4 text-sm">
                                    <div className="grid grid-cols-3 divide-x rounded-xl border text-center">
                                        {(
                                            [
                                                [__('Team'), selected.teamSize ?? 0],
                                                [__('Direct'), selected.directs ?? 0],
                                                [__('New'), selected.newThisMonth ?? 0],
                                            ] as const
                                        ).map(([k, v]) => (
                                            <span key={k} className="px-2 py-2">
                                                <span className="block text-lg font-bold tabular-nums">{v}</span>
                                                <span className="text-muted-foreground text-[11px] uppercase">{k}</span>
                                            </span>
                                        ))}
                                    </div>
                                    <dl className="divide-y">
                                        {[
                                            [__('Member ID'), String(selected.id)],
                                            [__('Joined'), selected.joinedAt],
                                            [__('Clothing rank'), selected.rank ? `CP${selected.rank}` : __('Not ranked')],
                                        ].map(([k, v]) => (
                                            <div key={k} className="flex justify-between py-2">
                                                <dt className="text-muted-foreground">{k}</dt>
                                                <dd className="font-medium">{v}</dd>
                                            </div>
                                        ))}
                                    </dl>
                                    {selected.path && selected.path.length > 0 && (
                                        <div>
                                            <p className="text-muted-foreground mb-1.5 text-xs font-semibold uppercase">{__('Sponsor line')}</p>
                                            <ol className="flex flex-wrap items-center gap-1 text-xs">
                                                {selected.path.map((p, i) => (
                                                    <li key={p.id} className="flex items-center gap-1">
                                                        <span className="bg-muted rounded-full px-2 py-0.5">{i === 0 ? __('You') : p.name}</span>
                                                        <ChevronRight className="text-muted-foreground size-3" aria-hidden />
                                                    </li>
                                                ))}
                                                <li className="rounded-full bg-[#990000] px-2 py-0.5 font-semibold text-white">{selected.name}</li>
                                            </ol>
                                        </div>
                                    )}
                                    {selected.status === 'dormant' && (
                                        <p className="rounded-lg bg-amber-50 p-3 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                                            {selected.restartBy
                                                ? __('Dormant: they keep their place if they buy a Books Package by :date.', {
                                                      date: formatDate(selected.restartBy),
                                                  })
                                                : __(
                                                      'Dormant: they keep their place if they buy a Books Package within their 30-day restart window.',
                                                  )}
                                        </p>
                                    )}
                                    <div className="grid grid-cols-2 gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                setView('tree');
                                                setFocus((selected.path ?? []).map((p) => p.id));
                                            }}
                                        >
                                            <Crosshair className="size-4" /> {__('Show in tree')}
                                        </Button>
                                        <Button asChild size="sm" className="bg-[#990000] hover:bg-[#7a0000]">
                                            <Link href="/team/health">
                                                <MessageSquareHeart className="size-4" /> {__('Send a note')}
                                            </Link>
                                        </Button>
                                    </div>
                                </CardContent>
                            </>
                        ) : (
                            <CardContent className="grid gap-3 pt-6 text-center text-sm">
                                <span className="mx-auto grid size-14 place-items-center rounded-full bg-[#990000]/10 text-[#990000]">
                                    <MousePointerClick className="size-6" aria-hidden />
                                </span>
                                <p className="font-semibold">{__('Select a member')}</p>
                                <p className="text-muted-foreground">
                                    {__(
                                        "Tap anyone in your team to see their status and team size. Photos are each member's profile picture, or the photo on their website.",
                                    )}
                                </p>
                            </CardContent>
                        )}
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}

function EmptyTeam() {
    return (
        <div className="py-10 text-center">
            <p className="font-semibold">{__('Your team starts with your link')}</p>
            <p className="text-muted-foreground mt-1 text-sm">
                {__('Share your personal link from the dashboard. Everyone who joins through it appears here.')}
            </p>
        </div>
    );
}
