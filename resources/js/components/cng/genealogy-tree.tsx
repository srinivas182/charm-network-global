import StatusBadge from '@/components/cng/status-badge';
import { getJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type MemberNode } from '@/types';
import { ChevronDown, ChevronRight, LoaderCircle } from 'lucide-react';
import { useState } from 'react';

interface Props {
    root: MemberNode;
    initialChildren: MemberNode[];
    /** URL returning { children: MemberNode[] } for a member. */
    childrenUrl: (id: number) => string;
    /** Deepest level that can be expanded (5 for members, unlimited for admins). */
    maxDepth?: number;
    selectedId?: number | null;
    onSelect?: (node: MemberNode) => void;
}

/**
 * Expandable genealogy tree. Loads one level at a time, so it stays fast for
 * teams of any size; keyboard and screen-reader friendly (role="tree").
 */
export default function GenealogyTree({ root, initialChildren, childrenUrl, maxDepth = Infinity, selectedId, onSelect }: Props) {
    return (
        <ul role="tree" aria-label={__('Team of :name', { name: root.name })} className="space-y-1">
            <TreeRow
                node={{ ...root, depth: 0 }}
                preloaded={initialChildren}
                childrenUrl={childrenUrl}
                maxDepth={maxDepth}
                selectedId={selectedId}
                onSelect={onSelect}
                defaultOpen
            />
        </ul>
    );
}

function TreeRow({
    node,
    preloaded,
    childrenUrl,
    maxDepth,
    selectedId,
    onSelect,
    defaultOpen = false,
}: {
    node: MemberNode;
    preloaded?: MemberNode[];
    childrenUrl: (id: number) => string;
    maxDepth: number;
    selectedId?: number | null;
    onSelect?: (node: MemberNode) => void;
    defaultOpen?: boolean;
}) {
    const [open, setOpen] = useState(defaultOpen);
    const [children, setChildren] = useState<MemberNode[] | null>(preloaded ?? null);
    const [loading, setLoading] = useState(false);
    const depth = node.depth ?? 0;
    const hasChildren = (node.directs ?? preloaded?.length ?? 0) > 0 || (node.teamSize ?? 0) > 0 || (preloaded?.length ?? 0) > 0;
    const canExpand = hasChildren && depth < maxDepth;

    const toggle = async () => {
        if (!canExpand) return;
        if (!open && children === null) {
            setLoading(true);
            try {
                const data = await getJson<{ children: MemberNode[] }>(childrenUrl(node.id));
                setChildren(data.children.map((c) => ({ ...c, depth: depth + 1 })));
            } finally {
                setLoading(false);
            }
        }
        setOpen((o) => !o);
    };

    return (
        <li role="treeitem" aria-expanded={canExpand ? open : undefined} aria-selected={selectedId === node.id}>
            <div
                className={cn(
                    'flex items-center gap-2 rounded-lg border bg-white px-2 py-2 dark:bg-transparent',
                    selectedId === node.id && 'border-primary ring-primary/30 ring-2',
                    node.status === 'dormant' && 'border-l-4 border-l-amber-500',
                    node.status === 'active' && 'border-l-4 border-l-emerald-600',
                )}
                style={{ marginLeft: Math.min(depth, 6) * 16 }}
            >
                <button
                    type="button"
                    onClick={toggle}
                    disabled={!canExpand}
                    aria-label={canExpand ? `${open ? __('Collapse') : __('Expand')} ${node.name}` : __(':name has no team yet', { name: node.name })}
                    className="text-muted-foreground hover:bg-muted grid size-8 shrink-0 place-items-center rounded-md disabled:opacity-30"
                >
                    {loading ? (
                        <LoaderCircle className="size-4 animate-spin" />
                    ) : open ? (
                        <ChevronDown className="size-4" />
                    ) : (
                        <ChevronRight className="size-4" />
                    )}
                </button>
                <button type="button" onClick={() => onSelect?.(node)} className="flex min-w-0 flex-1 items-center gap-3 text-left">
                    <span
                        className="bg-primary/10 text-primary grid size-8 shrink-0 place-items-center rounded-full text-xs font-bold"
                        aria-hidden="true"
                    >
                        {node.name.slice(0, 1)}
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className="block truncate text-sm font-semibold">{node.name}</span>
                        <span className="text-muted-foreground block text-xs">
                            {__('ID')} {node.id}
                            {depth > 0 && ` · Level ${depth}`}
                            {node.teamSize !== null && ` · team ${node.teamSize}`}
                        </span>
                    </span>
                    <StatusBadge status={node.status} className="hidden sm:inline-flex" />
                </button>
            </div>
            {open && children && children.length > 0 && (
                <ul role="group" className="mt-1 space-y-1">
                    {children.map((child) => (
                        <TreeRow
                            key={child.id}
                            node={{ ...child, depth: depth + 1 }}
                            childrenUrl={childrenUrl}
                            maxDepth={maxDepth}
                            selectedId={selectedId}
                            onSelect={onSelect}
                        />
                    ))}
                </ul>
            )}
        </li>
    );
}
