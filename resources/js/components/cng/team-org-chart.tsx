import { statusLabel } from '@/components/cng/status-badge';
import { Button } from '@/components/ui/button';
import { getJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type MemberNode, type MemberStatus } from '@/types';
import { formatDate } from '@/types/commerce';
import { ChevronDown, ChevronRight, Crosshair, Expand, LoaderCircle, Minus, Network, Plus, Rows3, Sparkles, Users } from 'lucide-react';
import { type PointerEvent as ReactPointerEvent, useCallback, useEffect, useRef, useState } from 'react';

interface Props {
    root: MemberNode;
    initialChildren: MemberNode[];
    /** Deepest level that can be opened (5 for members). */
    maxDepth: number;
    selectedId?: number | null;
    onSelect: (node: MemberNode) => void;
    /** Where a card's direct members are loaded from (members: /team/{id}/children; staff: /admin/genealogy/{id}/children). */
    childrenUrl?: (id: number) => string;
    /** Sponsor chain (ids from the root down to the parent) to open and highlight, e.g. after a search. */
    focusPath?: number[];
    /** Label on the root card ("You" for members, "Root" for staff). */
    rootLabel?: string;
}

/** Most cards the "show levels" control opens at once, so very large teams stay fast. */
export const MAX_AUTO_OPEN = 300;

/** Level colours, from the validated chart palette (L1 blue, L2 violet, L3 aqua, L4 orange, L5 pink). */
export const LEVEL_COLOR = ['#990000', 'var(--viz-books)', 'var(--viz-team)', 'var(--viz-active)', 'var(--viz-clothing)', 'var(--viz-other)'];

const ring: Record<MemberStatus, string> = {
    active: 'ring-emerald-500',
    pending: 'ring-slate-400',
    dormant: 'ring-amber-500',
    forfeited: 'ring-red-500',
    cancelled: 'ring-slate-300',
};

const pill: Record<MemberStatus, string> = {
    active: 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300',
    pending: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    dormant: 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300',
    forfeited: 'bg-red-50 text-red-800 dark:bg-red-950/50 dark:text-red-300',
    cancelled: 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400',
};

const dot: Record<MemberStatus, string> = {
    active: 'bg-emerald-500',
    pending: 'bg-slate-400',
    dormant: 'bg-amber-500',
    forfeited: 'bg-red-500',
    cancelled: 'bg-slate-300',
};

/** Avatar colours for members without a photo, picked from the member id so each person keeps theirs. */
const AVATAR = [
    'from-[#990000] to-[#5c0000]',
    'from-[#2370cd] to-[#0f4a96]',
    'from-[#6a4ce2] to-[#43309a]',
    'from-[#00a888] to-[#00735d]',
    'from-[#e76624] to-[#a8410e]',
    'from-[#c2477c] to-[#8a2453]',
];

/** Initials for a card without a photo: first letters of the first and last name. */
export function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';

    return ((parts[0][0] ?? '') + (parts.length > 1 ? (parts[parts.length - 1][0] ?? '') : '')).toUpperCase();
}

export function Avatar({ node, size = 'md', className }: { node: MemberNode; size?: 'sm' | 'md' | 'lg'; className?: string }) {
    const box =
        size === 'sm'
            ? 'size-8 text-xs ring-2 ring-offset-1'
            : size === 'lg'
              ? 'size-20 text-2xl ring-4 ring-offset-2'
              : 'size-12 text-base ring-[3px] ring-offset-2';

    return (
        <span
            className={cn(
                'ring-offset-card relative grid shrink-0 place-items-center overflow-hidden rounded-full',
                box,
                ring[node.status],
                className,
            )}
        >
            {node.photo ? (
                <img src={node.photo} alt="" className="size-full object-cover" loading="lazy" />
            ) : (
                <span className={cn('grid size-full place-items-center bg-gradient-to-br font-bold text-white', AVATAR[node.id % AVATAR.length])}>
                    {initials(node.name)}
                </span>
            )}
        </span>
    );
}

/**
 * Sprint 28b · the genealogy tree, redesigned: level-coloured connectors and cards, photo with a status
 * ring, CP rank, team size and new members this month on every card, a restart warning for dormant
 * members, fit-to-screen, "centre on me", a chart or outline layout (outline on phones), and a sponsor
 * chain that opens and highlights a searched member. Never shows anyone's earnings.
 */
export default function TeamOrgChart({ root, initialChildren, maxDepth, selectedId, onSelect, childrenUrl, focusPath, rootLabel }: Props) {
    const [kids, setKids] = useState<Record<number, MemberNode[]>>({ [root.id]: initialChildren });
    const [open, setOpen] = useState<Set<number>>(() => new Set([root.id]));
    const [loading, setLoading] = useState<Set<number>>(() => new Set());
    const [zoom, setZoom] = useState(1);
    const [levels, setLevels] = useState(1);
    const [busy, setBusy] = useState(false);
    const [layout, setLayout] = useState<'chart' | 'outline'>(() =>
        typeof window !== 'undefined' && window.matchMedia('(max-width: 640px)').matches ? 'outline' : 'chart',
    );
    const viewport = useRef<HTMLDivElement>(null);
    const canvas = useRef<HTMLDivElement>(null);
    const url = childrenUrl ?? ((id: number) => `/team/${id}/children`);
    const highlight = new Set(focusPath ?? []);
    const kidsRef = useRef(kids);
    kidsRef.current = kids;

    const load = useCallback(
        async (id: number): Promise<MemberNode[]> => {
            const known = kidsRef.current[id];
            if (known) return known;
            setLoading((s) => new Set(s).add(id));
            try {
                const data = await getJson<{ children: MemberNode[] }>(url(id));
                setKids((k) => ({ ...k, [id]: data.children }));

                return data.children;
            } finally {
                setLoading((s) => {
                    const n = new Set(s);
                    n.delete(id);

                    return n;
                });
            }
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [],
    );

    const toggle = async (node: MemberNode) => {
        if (open.has(node.id)) {
            setOpen((s) => {
                const n = new Set(s);
                n.delete(node.id);

                return n;
            });

            return;
        }
        await load(node.id);
        setOpen((s) => new Set(s).add(node.id));
    };

    /** Opens every card down to `depth` levels below the root (breadth first, capped). */
    const showLevels = async (depth: number) => {
        setLevels(depth);
        setBusy(true);
        try {
            const nextOpen = new Set<number>([root.id]);
            let frontier: MemberNode[] = initialChildren;
            let shown = frontier.length;
            for (let d = 1; d < depth && frontier.length > 0 && shown < MAX_AUTO_OPEN; d++) {
                const parents = frontier.filter((m) => (m.directs ?? 0) > 0).slice(0, MAX_AUTO_OPEN - shown);
                const results = await Promise.all(parents.map((m) => load(m.id)));
                parents.forEach((m) => nextOpen.add(m.id));
                frontier = results.flat();
                shown += frontier.length;
            }
            setOpen(nextOpen);
            window.setTimeout(() => fit(), 60);
        } finally {
            setBusy(false);
        }
    };

    /** Scales the chart so the whole visible tree fits the width of the frame. */
    const fit = useCallback(() => {
        const el = viewport.current;
        const inner = canvas.current;
        if (!el || !inner) return;
        const tree = inner.querySelector<HTMLElement>('ul[role=tree]');
        if (!tree) return;
        // Measure the tree itself (the canvas stretches to the frame), and keep cards readable (at least 55%).
        setZoom((z) => {
            const natural = tree.getBoundingClientRect().width / z + 64;
            const next = Math.min(1, Math.max(0.55, (el.clientWidth - 8) / natural));

            return +next.toFixed(2);
        });
    }, []);

    const centre = useCallback((id?: number) => {
        const el = viewport.current;
        const target = el?.querySelector<HTMLElement>(id ? `[data-node="${id}"]` : '[data-org-root]');
        if (!el || !target) return;
        const a = target.getBoundingClientRect();
        const b = el.getBoundingClientRect();
        el.scrollLeft += a.left + a.width / 2 - (b.left + el.clientWidth / 2);
        if (id) el.scrollTop += a.top + a.height / 2 - (b.top + el.clientHeight / 2);
    }, []);

    useEffect(() => {
        const onResize = () => centre();
        window.addEventListener('resize', onResize);

        return () => window.removeEventListener('resize', onResize);
    }, [centre]);

    useEffect(() => {
        const frame = window.requestAnimationFrame(() => centre());

        return () => window.cancelAnimationFrame(frame);
    }, [zoom, levels, busy, layout, centre]);

    // Open the sponsor chain to a searched member, then bring their card into view.
    const pathKey = (focusPath ?? []).join(',');
    useEffect(() => {
        if (!focusPath || focusPath.length === 0) return;
        let cancelled = false;
        (async () => {
            for (const id of focusPath) {
                await load(id);
                if (cancelled) return;
                setOpen((s) => new Set(s).add(id));
            }
            window.setTimeout(() => !cancelled && centre(selectedId ?? undefined), 120);
        })();

        return () => {
            cancelled = true;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pathKey]);

    // Drag the background to move around.
    const drag = useRef<{ x: number; y: number; left: number; top: number } | null>(null);
    const onPointerDown = (e: ReactPointerEvent<HTMLDivElement>) => {
        if ((e.target as HTMLElement).closest('button') || e.pointerType === 'touch') return;
        const el = viewport.current;
        if (!el) return;
        drag.current = { x: e.clientX, y: e.clientY, left: el.scrollLeft, top: el.scrollTop };
        el.setPointerCapture(e.pointerId);
    };
    const onPointerMove = (e: ReactPointerEvent<HTMLDivElement>) => {
        const el = viewport.current;
        if (!el || !drag.current) return;
        el.scrollLeft = drag.current.left - (e.clientX - drag.current.x);
        el.scrollTop = drag.current.top - (e.clientY - drag.current.y);
    };
    const onPointerUp = () => {
        drag.current = null;
    };

    const cardProps = (node: MemberNode, depth: number) => {
        const children = kids[node.id] ?? [];

        return {
            node,
            depth,
            rootLabel: depth === 0 ? (rootLabel ?? __('You')) : null,
            selected: selectedId === node.id,
            onPath: highlight.has(node.id),
            open: open.has(node.id) && children.length > 0,
            loading: loading.has(node.id),
            canOpen: depth < maxDepth && (depth === 0 ? children.length > 0 : (node.directs ?? 0) > 0),
            directCount: depth === 0 ? children.length : (node.directs ?? 0),
            onSelect: () => onSelect(node),
            onToggle: () => toggle(node),
        };
    };

    const renderNode = (node: MemberNode, depth: number) => {
        const children = kids[node.id] ?? [];
        const props = cardProps(node, depth);

        return (
            <li key={node.id} role="treeitem" aria-expanded={props.canOpen ? props.open : undefined} aria-level={depth + 1}>
                {layout === 'chart' ? <OrgCard {...props} /> : <OutlineRow {...props} />}
                {props.open && (
                    <ul role="group" data-depth={depth + 1}>
                        {children.map((c) => renderNode({ ...c, depth: depth + 1 }, depth + 1))}
                    </ul>
                )}
            </li>
        );
    };

    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap items-center gap-2">
                <div className="bg-muted/60 inline-flex rounded-lg p-1" role="group" aria-label={__('Layout')}>
                    {(
                        [
                            ['chart', Network, __('Chart')],
                            ['outline', Rows3, __('Outline')],
                        ] as const
                    ).map(([key, Icon, label]) => (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={layout === key}
                            onClick={() => setLayout(key)}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-semibold transition',
                                layout === key ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Icon className="size-3.5" /> {label}
                        </button>
                    ))}
                </div>
                <label className="flex items-center gap-2 text-sm">
                    <span className="text-muted-foreground hidden sm:inline">{__('Show levels')}</span>
                    <select
                        aria-label={__('Show levels')}
                        className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                        value={levels}
                        disabled={busy}
                        onChange={(e) => showLevels(Number(e.target.value))}
                    >
                        {Array.from({ length: maxDepth }, (_, i) => i + 1).map((n) => (
                            <option key={n} value={n}>
                                {n === 1 ? __('Level 1') : __('Levels 1–:n', { n })}
                            </option>
                        ))}
                    </select>
                </label>
                {busy && <LoaderCircle className="text-muted-foreground size-4 animate-spin" aria-label={__('Loading')} />}
                {layout === 'chart' && (
                    <div className="ml-auto inline-flex items-center gap-1 rounded-lg border p-1" role="group" aria-label={__('Zoom')}>
                        <Button
                            size="icon"
                            variant="ghost"
                            className="size-8"
                            aria-label={__('Zoom out')}
                            onClick={() => setZoom((z) => Math.max(0.35, +(z - 0.1).toFixed(2)))}
                        >
                            <Minus className="size-4" />
                        </Button>
                        <span className="w-11 text-center text-xs tabular-nums">{Math.round(zoom * 100)}%</span>
                        <Button
                            size="icon"
                            variant="ghost"
                            className="size-8"
                            aria-label={__('Zoom in')}
                            onClick={() => setZoom((z) => Math.min(1.3, +(z + 0.1).toFixed(2)))}
                        >
                            <Plus className="size-4" />
                        </Button>
                        <Button size="sm" variant="ghost" className="h-8 gap-1 px-2 text-xs" onClick={fit} aria-label={__('Fit to screen')}>
                            <Expand className="size-3.5" /> <span className="hidden md:inline">{__('Fit')}</span>
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            className="h-8 gap-1 px-2 text-xs"
                            onClick={() => centre()}
                            aria-label={__('Centre on top')}
                        >
                            <Crosshair className="size-3.5" /> <span className="hidden md:inline">{__('Centre')}</span>
                        </Button>
                    </div>
                )}
            </div>

            <div
                ref={viewport}
                className={cn(
                    'relative max-h-[72vh] min-h-72 overflow-auto rounded-xl border',
                    layout === 'chart'
                        ? 'cursor-grab bg-[radial-gradient(circle,_rgb(0_0_0/0.07)_1px,_transparent_1px)] [background-size:20px_20px] active:cursor-grabbing dark:bg-[radial-gradient(circle,_rgb(255_255_255/0.06)_1px,_transparent_1px)]'
                        : 'bg-card',
                )}
                onPointerDown={layout === 'chart' ? onPointerDown : undefined}
                onPointerMove={layout === 'chart' ? onPointerMove : undefined}
                onPointerUp={onPointerUp}
                onPointerCancel={onPointerUp}
            >
                {layout === 'chart' ? (
                    <div ref={canvas} className="cng-org mx-auto w-max min-w-full px-8 py-8" style={{ zoom }}>
                        <ul role="tree" aria-label={__('Team of :name', { name: root.name })} data-depth={0}>
                            {renderNode({ ...root, depth: 0 }, 0)}
                        </ul>
                    </div>
                ) : (
                    <div className="cng-outline p-2 sm:p-3">
                        <ul role="tree" aria-label={__('Team of :name', { name: root.name })} data-depth={0}>
                            {renderNode({ ...root, depth: 0 }, 0)}
                        </ul>
                    </div>
                )}
            </div>
            <Legend maxDepth={maxDepth} />
        </div>
    );
}

interface CardProps {
    node: MemberNode;
    depth: number;
    rootLabel: string | null;
    selected: boolean;
    onPath: boolean;
    open: boolean;
    loading: boolean;
    canOpen: boolean;
    directCount: number;
    onSelect: () => void;
    onToggle: () => void;
}

function OrgCard({ node, depth, rootLabel, selected, onPath, open, loading, canOpen, directCount, onSelect, onToggle }: CardProps) {
    const isRoot = rootLabel !== null;
    const color = LEVEL_COLOR[Math.min(depth, LEVEL_COLOR.length - 1)];
    const team = isRoot ? directCount : (node.teamSize ?? 0);

    return (
        <div
            data-node={node.id}
            data-org-root={isRoot ? '' : undefined}
            className={cn(
                'bg-card relative w-48 overflow-hidden rounded-2xl border text-left shadow-[0_1px_2px_rgb(0_0_0/0.04),0_8px_24px_-12px_rgb(0_0_0/0.18)] transition',
                'hover:-translate-y-0.5 hover:shadow-[0_2px_4px_rgb(0_0_0/0.06),0_14px_30px_-12px_rgb(0_0_0/0.28)]',
                isRoot && 'border-[#990000]/40',
                onPath && 'ring-2 ring-sky-400/70',
                selected && 'ring-2 ring-[#990000]',
            )}
        >
            <span className="block h-1.5" style={{ background: color }} aria-hidden />
            <button
                type="button"
                onClick={onSelect}
                className="flex w-full items-center gap-2.5 px-2.5 pt-3 text-left focus-visible:outline-2"
                aria-label={node.name}
            >
                <Avatar node={node} />
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm leading-tight font-semibold">{node.name}</span>
                    <span className="text-muted-foreground block text-xs">
                        {__('ID')} {node.id}
                    </span>
                    <span className="mt-1 flex flex-wrap items-center gap-1">
                        <span className="rounded px-1.5 py-px text-[10px] font-bold text-white" style={{ background: color }}>
                            {isRoot ? rootLabel : `L${depth}`}
                        </span>
                        {node.rank ? (
                            <span className="rounded bg-gradient-to-r from-amber-400 to-amber-500 px-1.5 py-px text-[10px] font-bold text-amber-950">
                                CP{node.rank}
                            </span>
                        ) : null}
                        <span className={cn('inline-flex items-center gap-1 rounded px-1.5 py-px text-[10px] font-semibold', pill[node.status])}>
                            <span className={cn('size-1.5 rounded-full', dot[node.status])} aria-hidden />
                            {__(statusLabel(node.status))}
                        </span>
                    </span>
                </span>
            </button>

            <div className="mx-2.5 mt-2.5 grid grid-cols-2 divide-x rounded-lg border text-center">
                <span className="px-2 py-1.5">
                    <span className="block text-sm font-bold tabular-nums">{team}</span>
                    <span className="text-muted-foreground block text-[10px] tracking-wide uppercase">{isRoot ? __('Direct') : __('Team')}</span>
                </span>
                <span className="px-2 py-1.5">
                    <span
                        className={cn(
                            'block text-sm font-bold tabular-nums',
                            (node.newThisMonth ?? 0) > 0 && 'text-emerald-600 dark:text-emerald-400',
                        )}
                    >
                        {(node.newThisMonth ?? 0) > 0 ? `+${node.newThisMonth}` : (node.newThisMonth ?? 0)}
                    </span>
                    <span className="text-muted-foreground block text-[10px] tracking-wide uppercase" title={__('New this month')}>
                        {__('New')}
                    </span>
                </span>
            </div>

            {node.restartBy && (
                <p className="mx-3 mt-2 rounded-md bg-amber-50 px-2 py-1 text-[11px] font-medium text-amber-900 dark:bg-amber-950/50 dark:text-amber-200">
                    {__('Restart by :date', { date: formatDate(node.restartBy) })}
                </p>
            )}

            {canOpen ? (
                <button
                    type="button"
                    onClick={onToggle}
                    className="text-muted-foreground hover:bg-muted mt-2 flex min-h-9 w-full items-center justify-center gap-1.5 border-t text-xs font-medium"
                    aria-label={open ? __('Hide team of :name', { name: node.name }) : __('Show team of :name', { name: node.name })}
                >
                    {loading ? <LoaderCircle className="size-3.5 animate-spin" /> : <Users className="size-3.5" />}
                    {open ? __('Hide team') : __(':count direct', { count: directCount })}
                    <ChevronDown className={cn('size-3.5 transition-transform', open && 'rotate-180')} />
                </button>
            ) : (
                <span className="text-muted-foreground mt-2 flex min-h-9 items-center justify-center border-t text-xs">
                    {isRoot ? '' : depth >= 5 ? __('Level 5 is the last paid level') : __('No team yet')}
                </span>
            )}
        </div>
    );
}

function OutlineRow({ node, depth, rootLabel, selected, onPath, open, loading, canOpen, directCount, onSelect, onToggle }: CardProps) {
    const isRoot = rootLabel !== null;
    const color = LEVEL_COLOR[Math.min(depth, LEVEL_COLOR.length - 1)];

    return (
        <div
            data-node={node.id}
            data-org-root={isRoot ? '' : undefined}
            className={cn(
                'hover:bg-muted/60 flex items-center gap-2 rounded-lg py-1.5 pr-2',
                onPath && 'bg-sky-50 dark:bg-sky-950/30',
                selected && 'bg-[#990000]/[0.06] ring-1 ring-[#990000]/40',
            )}
        >
            {canOpen ? (
                <button
                    type="button"
                    onClick={onToggle}
                    className="hover:bg-muted grid size-7 shrink-0 place-items-center rounded-md"
                    aria-label={open ? __('Hide team of :name', { name: node.name }) : __('Show team of :name', { name: node.name })}
                >
                    {loading ? (
                        <LoaderCircle className="size-4 animate-spin" />
                    ) : (
                        <ChevronRight className={cn('size-4 transition-transform', open && 'rotate-90')} />
                    )}
                </button>
            ) : (
                <span className="size-7 shrink-0" />
            )}
            <button type="button" onClick={onSelect} className="flex min-w-0 flex-1 items-center gap-2.5 text-left" aria-label={node.name}>
                <Avatar node={node} size="sm" />
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold">{node.name}</span>
                    <span className="text-muted-foreground flex flex-wrap items-center gap-x-2 text-xs">
                        <span>
                            {__('ID')} {node.id}
                        </span>
                        <span className="inline-flex items-center gap-1">
                            <span className={cn('size-1.5 rounded-full', dot[node.status])} aria-hidden />
                            {__(statusLabel(node.status))}
                        </span>
                        {node.restartBy && (
                            <span className="text-amber-700 dark:text-amber-400">{__('Restart by :date', { date: formatDate(node.restartBy) })}</span>
                        )}
                    </span>
                </span>
            </button>
            {node.rank ? <span className="rounded bg-amber-400 px-1.5 py-px text-[10px] font-bold text-amber-950">CP{node.rank}</span> : null}
            <span className="rounded px-1.5 py-px text-[10px] font-bold text-white" style={{ background: color }}>
                {isRoot ? rootLabel : `L${depth}`}
            </span>
            <span className="text-muted-foreground w-14 text-right text-xs tabular-nums">
                <Users className="mr-0.5 inline size-3" aria-hidden />
                {isRoot ? directCount : (node.teamSize ?? 0)}
            </span>
        </div>
    );
}

function Legend({ maxDepth }: { maxDepth: number }) {
    return (
        <div className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs">
            {(['active', 'pending', 'dormant'] as const).map((s) => (
                <span key={s} className="inline-flex items-center gap-1.5">
                    <span className={cn('size-2.5 rounded-full', dot[s])} aria-hidden /> {__(statusLabel(s))}
                </span>
            ))}
            <span className="inline-flex items-center gap-1.5">
                {Array.from({ length: Math.min(maxDepth, LEVEL_COLOR.length - 1) }, (_, i) => (
                    <span key={i} className="rounded px-1 text-[10px] font-bold text-white" style={{ background: LEVEL_COLOR[i + 1] }}>
                        L{i + 1}
                    </span>
                ))}
                {__('levels below the top card')}
            </span>
            <span className="inline-flex items-center gap-1">
                <Sparkles className="size-3" aria-hidden /> {__('CP = clothing rank this cycle · drag the chart to move around')}
            </span>
        </div>
    );
}
