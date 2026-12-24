import { statusLabel } from '@/components/cng/status-badge';
import { Button } from '@/components/ui/button';
import { getJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type MemberNode, type MemberStatus } from '@/types';
import { ChevronDown, ChevronUp, LoaderCircle, Maximize2, Minus, Plus, Users } from 'lucide-react';
import { type PointerEvent as ReactPointerEvent, useCallback, useEffect, useRef, useState } from 'react';

interface Props {
    root: MemberNode;
    initialChildren: MemberNode[];
    /** Deepest level that can be opened (5 for members). */
    maxDepth: number;
    selectedId?: number | null;
    onSelect: (node: MemberNode) => void;
}

/** Most cards the "show levels" control opens at once, so very large teams stay fast. */
export const MAX_AUTO_OPEN = 300;

const ring: Record<MemberStatus, string> = {
    active: 'ring-emerald-500',
    pending: 'ring-slate-400',
    dormant: 'ring-amber-500',
    forfeited: 'ring-red-500',
    cancelled: 'ring-slate-300',
};

const dot: Record<MemberStatus, string> = {
    active: 'bg-emerald-500',
    pending: 'bg-slate-400',
    dormant: 'bg-amber-500',
    forfeited: 'bg-red-500',
    cancelled: 'bg-slate-300',
};

/** Initials for a card without a photo: first letters of the first and last name. */
export function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';

    return ((parts[0][0] ?? '') + (parts.length > 1 ? (parts[parts.length - 1][0] ?? '') : '')).toUpperCase();
}

/**
 * Sprint 25f · My team as a visual org chart: photo or initials, name, ID, rank and status on
 * each card, with connectors between levels. Opens one level at a time (or several with "Show
 * levels"), zooms, and pans by dragging. Never shows anyone's earnings.
 */
export default function TeamOrgChart({ root, initialChildren, maxDepth, selectedId, onSelect }: Props) {
    const [kids, setKids] = useState<Record<number, MemberNode[]>>({ [root.id]: initialChildren });
    const [open, setOpen] = useState<Set<number>>(() => new Set([root.id]));
    const [loading, setLoading] = useState<Set<number>>(() => new Set());
    const [zoom, setZoom] = useState(1);
    const [levels, setLevels] = useState(1);
    const [busy, setBusy] = useState(false);
    const viewport = useRef<HTMLDivElement>(null);

    const load = useCallback(
        async (id: number): Promise<MemberNode[]> => {
            if (kids[id]) return kids[id];
            setLoading((s) => new Set(s).add(id));
            try {
                const data = await getJson<{ children: MemberNode[] }>(`/team/${id}/children`);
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
        [kids],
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

    /** Opens every card down to `depth` levels below you (breadth first, capped). */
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
        } finally {
            setBusy(false);
        }
    };

    // Keep "you" in the middle: on load, after levels open, on zoom and when the window changes size.
    const centre = useCallback(() => {
        const el = viewport.current;
        const me = el?.querySelector<HTMLElement>('[data-org-root]');
        if (!el || !me) return;
        const a = me.getBoundingClientRect();
        const b = el.getBoundingClientRect();
        el.scrollLeft += a.left + a.width / 2 - (b.left + el.clientWidth / 2);
    }, []);

    useEffect(() => {
        if (window.matchMedia('(max-width: 640px)').matches) setZoom(0.8);
        window.addEventListener('resize', centre);

        return () => window.removeEventListener('resize', centre);
    }, [centre]);

    useEffect(() => {
        const frame = window.requestAnimationFrame(centre);

        return () => window.cancelAnimationFrame(frame);
    }, [zoom, levels, busy, centre]);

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

    const renderNode = (node: MemberNode, depth: number) => {
        const children = kids[node.id] ?? [];
        const isOpen = open.has(node.id) && children.length > 0;

        return (
            <li key={node.id} role="treeitem" aria-expanded={(node.directs ?? 0) > 0 ? isOpen : undefined} aria-level={depth + 1}>
                <OrgCard
                    node={node}
                    depth={depth}
                    isMe={depth === 0}
                    selected={selectedId === node.id}
                    open={isOpen}
                    loading={loading.has(node.id)}
                    canOpen={depth < maxDepth && (depth === 0 ? children.length > 0 : (node.directs ?? 0) > 0)}
                    directCount={depth === 0 ? children.length : (node.directs ?? 0)}
                    onSelect={() => onSelect(node)}
                    onToggle={() => toggle(node)}
                />
                {isOpen && <ul role="group">{children.map((c) => renderNode({ ...c, depth: depth + 1 }, depth + 1))}</ul>}
            </li>
        );
    };

    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap items-center gap-2">
                <label className="flex items-center gap-2 text-sm">
                    <span className="text-muted-foreground">{__('Show levels')}</span>
                    <select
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
                <div className="ml-auto inline-flex items-center gap-1 rounded-lg border p-1" role="group" aria-label={__('Zoom')}>
                    <Button
                        size="icon"
                        variant="ghost"
                        className="size-8"
                        aria-label={__('Zoom out')}
                        onClick={() => setZoom((z) => Math.max(0.5, +(z - 0.1).toFixed(2)))}
                    >
                        <Minus className="size-4" />
                    </Button>
                    <span className="w-12 text-center text-xs tabular-nums">{Math.round(zoom * 100)}%</span>
                    <Button
                        size="icon"
                        variant="ghost"
                        className="size-8"
                        aria-label={__('Zoom in')}
                        onClick={() => setZoom((z) => Math.min(1.3, +(z + 0.1).toFixed(2)))}
                    >
                        <Plus className="size-4" />
                    </Button>
                    <Button size="icon" variant="ghost" className="size-8" aria-label={__('Reset zoom')} onClick={() => setZoom(1)}>
                        <Maximize2 className="size-4" />
                    </Button>
                </div>
            </div>

            <div
                ref={viewport}
                className="bg-muted/30 relative max-h-[70vh] min-h-72 cursor-grab overflow-auto rounded-xl border bg-[radial-gradient(circle,_rgb(0_0_0/0.06)_1px,_transparent_1px)] [background-size:18px_18px] active:cursor-grabbing"
                onPointerDown={onPointerDown}
                onPointerMove={onPointerMove}
                onPointerUp={onPointerUp}
                onPointerCancel={onPointerUp}
            >
                <div className="cng-org mx-auto w-max min-w-full px-6 py-6" style={{ zoom }}>
                    <ul role="tree" aria-label={__('Team of :name', { name: root.name })}>
                        {renderNode({ ...root, depth: 0 }, 0)}
                    </ul>
                </div>
            </div>
            <Legend />
        </div>
    );
}

function OrgCard({
    node,
    depth,
    isMe,
    selected,
    open,
    loading,
    canOpen,
    directCount,
    onSelect,
    onToggle,
}: {
    node: MemberNode;
    depth: number;
    isMe: boolean;
    selected: boolean;
    open: boolean;
    loading: boolean;
    canOpen: boolean;
    directCount: number;
    onSelect: () => void;
    onToggle: () => void;
}) {
    return (
        <div
            data-org-root={isMe ? '' : undefined}
            className={cn(
                'bg-card relative flex w-44 flex-col items-center rounded-2xl border px-3 pt-3 pb-2 text-center shadow-sm transition-shadow',
                isMe &&
                    'border-[#990000]/40 bg-gradient-to-b from-[#fff5f5] to-white dark:border-[#990000]/60 dark:from-[#2a1214] dark:to-neutral-900',
                selected && 'ring-2 ring-[#990000]',
            )}
        >
            <span className="bg-muted text-muted-foreground absolute top-2 left-2 rounded-full px-1.5 py-0.5 text-[10px] font-semibold">
                {isMe ? __('You') : `L${depth}`}
            </span>
            {node.rank ? (
                <span className="absolute top-2 right-2 rounded-full bg-[#990000] px-1.5 py-0.5 text-[10px] font-bold text-white">CP{node.rank}</span>
            ) : null}
            <button
                type="button"
                onClick={onSelect}
                className="flex w-full flex-col items-center gap-1.5 rounded-lg focus-visible:outline-2"
                aria-label={node.name}
            >
                <span
                    className={cn(
                        'relative grid size-14 place-items-center overflow-hidden rounded-full ring-[3px] ring-offset-2',
                        ring[node.status],
                    )}
                >
                    {node.photo ? (
                        <img src={node.photo} alt="" className="size-full object-cover" loading="lazy" />
                    ) : (
                        <span className="grid size-full place-items-center bg-gradient-to-br from-[#990000] to-[#5c0000] text-lg font-bold text-white">
                            {initials(node.name)}
                        </span>
                    )}
                </span>
                <span className="w-full truncate text-sm font-semibold">{node.name}</span>
                <span className="text-muted-foreground text-xs">
                    {__('ID')} {node.id}
                </span>
                <span className="inline-flex items-center gap-1 text-xs">
                    <span className={cn('size-2 rounded-full', dot[node.status])} aria-hidden />
                    {__(statusLabel(node.status))}
                </span>
            </button>
            {canOpen ? (
                <button
                    type="button"
                    onClick={onToggle}
                    className="text-muted-foreground hover:bg-muted mt-1.5 inline-flex min-h-8 w-full items-center justify-center gap-1 rounded-md text-xs"
                    aria-label={open ? __('Hide team of :name', { name: node.name }) : __('Show team of :name', { name: node.name })}
                >
                    {loading ? <LoaderCircle className="size-3.5 animate-spin" /> : <Users className="size-3.5" />}
                    {isMe ? __(':count direct', { count: directCount }) : __(':count in team', { count: node.teamSize ?? 0 })}
                    {open ? <ChevronUp className="size-3.5" /> : <ChevronDown className="size-3.5" />}
                </button>
            ) : (
                <span className="text-muted-foreground mt-1.5 min-h-8 text-xs leading-8">
                    {isMe ? '' : (node.teamSize ?? 0) > 0 ? __(':count in team', { count: node.teamSize ?? 0 }) : __('No team yet')}
                </span>
            )}
        </div>
    );
}

function Legend() {
    return (
        <p className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
            {(['active', 'pending', 'dormant'] as const).map((s) => (
                <span key={s} className="inline-flex items-center gap-1.5">
                    <span className={cn('size-2.5 rounded-full', dot[s])} aria-hidden /> {__(statusLabel(s))}
                </span>
            ))}
            <span>{__('CP = clothing rank this cycle · L = level below you · drag to move around')}</span>
        </p>
    );
}
