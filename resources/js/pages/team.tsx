import GenealogyTree from '@/components/cng/genealogy-tree';
import StatusBadge, { statusLabel } from '@/components/cng/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useIsMobile } from '@/hooks/use-mobile';
import AppLayout from '@/layouts/app-layout';
import { getJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type MemberNode, type MemberStatus } from '@/types';
import { Head, router } from '@inertiajs/react';
import { LifeBuoy, ListTree, Rows3, Search } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Props {
    me: MemberNode;
    levels: Record<string, Partial<Record<MemberStatus, number>>>;
    children: MemberNode[];
    list: { level: number; needsHelp: boolean; q: string; items: MemberNode[]; page: number; lastPage: number; total: number };
}

/** D5 · My team — tree on desktop, list grouped by level on phones, with a "needs help" filter. */
export default function Team({ me, levels, children, list }: Props) {
    const isMobile = useIsMobile();
    const [view, setView] = useState<'tree' | 'list'>('tree');
    const [selected, setSelected] = useState<(MemberNode & { teamSize?: number }) | null>(null);
    const [query, setQuery] = useState(list.q);

    useEffect(() => {
        if (isMobile) setView('list');
    }, [isMobile]);

    const select = async (node: MemberNode) => {
        if (node.id === me.id) return setSelected(null);
        const data = await getJson<{ member: MemberNode; teamSize: number }>(`/team/${node.id}`);
        setSelected({ ...data.member, teamSize: data.teamSize });
    };

    const visit = (params: Partial<{ level: number; needs_help: number; q: string; page: number }>) =>
        router.get(
            '/team',
            { level: list.level, needs_help: list.needsHelp ? 1 : 0, q: list.q, ...params },
            { preserveState: true, preserveScroll: true, only: ['list'] },
        );

    const total = (lvl: string) => Object.values(levels[lvl] ?? {}).reduce((a, b) => a + (b ?? 0), 0);

    return (
        <AppLayout breadcrumbs={[{ title: __('My team'), href: '/team' }]}>
            <Head title={__('My team')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <h1 className="text-2xl font-semibold tracking-tight">{__('My team')}</h1>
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

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    {[1, 2, 3, 4, 5].map((lvl) => (
                        <button
                            key={lvl}
                            type="button"
                            onClick={() => {
                                setView('list');
                                visit({ level: lvl, page: 1 });
                            }}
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
                            <CardContent className="pt-6">
                                {children.length === 0 ? (
                                    <EmptyTeam />
                                ) : (
                                    <GenealogyTree
                                        root={me}
                                        initialChildren={children}
                                        childrenUrl={(id) => `/team/${id}/children`}
                                        maxDepth={5}
                                        selectedId={selected?.id}
                                        onSelect={select}
                                    />
                                )}
                            </CardContent>
                        ) : (
                            <>
                                <CardHeader className="gap-3">
                                    <CardTitle className="text-base">
                                        {__('Level')} {list.level} · {list.total} {list.needsHelp ? 'dormant' : 'members'}
                                    </CardTitle>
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
                                                className="pl-9"
                                                value={query}
                                                onChange={(e) => setQuery(e.target.value)}
                                            />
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
                                                        <span
                                                            className="bg-primary/10 text-primary grid size-9 place-items-center rounded-full text-sm font-bold"
                                                            aria-hidden="true"
                                                        >
                                                            {m.name.slice(0, 1)}
                                                        </span>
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

                    <Card className="h-fit">
                        <CardHeader>
                            <CardTitle className="text-base">{selected ? selected.name : __('Select a member')}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-sm">
                            {selected ? (
                                <dl className="divide-y">
                                    {[
                                        [__('Member ID'), String(selected.id)],
                                        [__('Level'), `Level ${selected.depth}`],
                                        [__('Status'), statusLabel(selected.status)],
                                        [__('Joined'), selected.joinedAt],
                                        [__('Their team'), `${selected.teamSize ?? 0} members`],
                                    ].map(([k, v]) => (
                                        <div key={k} className="flex justify-between py-2">
                                            <dt className="text-muted-foreground">{k}</dt>
                                            <dd className="font-medium">{v}</dd>
                                        </div>
                                    ))}
                                </dl>
                            ) : (
                                <p className="text-muted-foreground">{__('Tap anyone in your team to see their status and team size.')}</p>
                            )}
                            {selected?.status === 'dormant' && (
                                <p className="mt-3 rounded-md bg-amber-50 p-3 text-amber-900">
                                    {__('Dormant: they keep their place if they buy a Books Package within their 30-day restart window.')}
                                </p>
                            )}
                        </CardContent>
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
