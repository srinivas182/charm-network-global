import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { closestCenter, DndContext, KeyboardSensor, PointerSensor, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core';
import { arrayMove, SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { ArrowDown, ArrowUp, ChevronDown, Copy, GripVertical, Plus, Trash2 } from 'lucide-react';
import { useId } from 'react';
import { type Block, type BlockData, type BlockType, type MediaItem } from '../types';
import { emptyData, emptyItem, SCHEMA, summary, type FieldSpec } from './block-schema';
import MediaPicker from './media-picker';
import RichTextEditor from './rich-text-editor';

interface Props {
    blocks: Block[];
    onChange: (blocks: Block[]) => void;
    library: MediaItem[];
    onUploaded: (m: MediaItem) => void;
    allowed: BlockType[];
    focused: string | null;
    onFocus: (id: string | null) => void;
}

const newId = () =>
    typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `b-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

/** Drag-and-drop list of a page's blocks. Each block opens to edit its fields. */
export default function BlockEditor({ blocks, onChange, library, onUploaded, allowed, focused, onFocus }: Props) {
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );

    const update = (id: string, data: BlockData) => onChange(blocks.map((b) => (b.id === id ? { ...b, data } : b)));
    const move = (from: number, to: number) => to >= 0 && to < blocks.length && onChange(arrayMove(blocks, from, to));
    const add = (type: BlockType, at = blocks.length) => {
        const block = { id: newId(), type, data: emptyData(type) };
        onChange([...blocks.slice(0, at), block, ...blocks.slice(at)]);
        onFocus(block.id);
    };

    const onDragEnd = (e: DragEndEvent) => {
        if (!e.over || e.active.id === e.over.id) return;
        move(
            blocks.findIndex((b) => b.id === e.active.id),
            blocks.findIndex((b) => b.id === e.over!.id),
        );
    };

    return (
        <div className="space-y-3">
            {blocks.length === 0 && (
                <p className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">
                    This page is empty. Add the first block.
                </p>
            )}
            <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
                <SortableContext items={blocks.map((b) => b.id)} strategy={verticalListSortingStrategy}>
                    {blocks.map((b, i) => (
                        <SortableBlock
                            key={b.id}
                            block={b}
                            index={i}
                            count={blocks.length}
                            open={focused === b.id}
                            onToggle={() => onFocus(focused === b.id ? null : b.id)}
                            onChange={(data) => update(b.id, data)}
                            onMove={(to) => move(i, to)}
                            onDuplicate={() => {
                                const copy = { ...b, id: newId(), data: structuredClone(b.data) };
                                onChange([...blocks.slice(0, i + 1), copy, ...blocks.slice(i + 1)]);
                                onFocus(copy.id);
                            }}
                            onDelete={() => {
                                if (window.confirm(`Remove the "${SCHEMA[b.type].label}" block?`)) onChange(blocks.filter((x) => x.id !== b.id));
                            }}
                            library={library}
                            onUploaded={onUploaded}
                        />
                    ))}
                </SortableContext>
            </DndContext>
            <AddBlock allowed={allowed} onAdd={(type) => add(type)} />
        </div>
    );
}

function AddBlock({ allowed, onAdd }: { allowed: BlockType[]; onAdd: (t: BlockType) => void }) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button type="button" variant="outline" className="w-full border-dashed">
                    <Plus /> Add a block
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="center" className="max-h-[60svh] w-80 overflow-y-auto">
                {allowed.map((type) => (
                    <DropdownMenuItem key={type} onSelect={() => onAdd(type)} className="flex flex-col items-start gap-0.5 py-2">
                        <span className="font-medium">{SCHEMA[type].label}</span>
                        <span className="text-muted-foreground text-xs">{SCHEMA[type].description}</span>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

interface BlockProps {
    block: Block;
    index: number;
    count: number;
    open: boolean;
    onToggle: () => void;
    onChange: (data: BlockData) => void;
    onMove: (to: number) => void;
    onDuplicate: () => void;
    onDelete: () => void;
    library: MediaItem[];
    onUploaded: (m: MediaItem) => void;
}

function SortableBlock({ block, index, count, open, onToggle, onChange, onMove, onDuplicate, onDelete, library, onUploaded }: BlockProps) {
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({ id: block.id });
    const schema = SCHEMA[block.type];

    return (
        <section
            ref={setNodeRef}
            style={{ transform: CSS.Transform.toString(transform), transition }}
            className={cn(
                'bg-card rounded-lg border shadow-xs',
                isDragging && 'relative z-10 shadow-lg ring-2 ring-[#990000]/40',
                open && 'ring-1 ring-[#990000]/30',
            )}
        >
            <header className="flex items-center gap-1 p-1.5">
                <button
                    ref={setActivatorNodeRef}
                    type="button"
                    {...attributes}
                    {...listeners}
                    className="text-muted-foreground hover:bg-muted grid size-9 cursor-grab touch-none place-items-center rounded active:cursor-grabbing"
                    aria-label={`Drag to move the ${schema.label} block`}
                >
                    <GripVertical className="size-4" />
                </button>
                <button
                    type="button"
                    onClick={onToggle}
                    className="flex min-w-0 flex-1 items-center gap-2 rounded px-1 py-1.5 text-left"
                    aria-expanded={open}
                >
                    <span className="bg-muted text-muted-foreground rounded px-1.5 py-0.5 text-[11px] font-semibold tabular-nums">{index + 1}</span>
                    <span className="min-w-0">
                        <span className="block text-sm font-medium">{schema.label}</span>
                        <span className="text-muted-foreground block truncate text-xs">{summary(block.data) || schema.description}</span>
                    </span>
                    <ChevronDown className={cn('text-muted-foreground ml-auto size-4 shrink-0 transition-transform', open && 'rotate-180')} />
                </button>
                <IconButton label="Move up" disabled={index === 0} onClick={() => onMove(index - 1)}>
                    <ArrowUp />
                </IconButton>
                <IconButton label="Move down" disabled={index === count - 1} onClick={() => onMove(index + 1)}>
                    <ArrowDown />
                </IconButton>
                <IconButton label="Duplicate" onClick={onDuplicate}>
                    <Copy />
                </IconButton>
                <IconButton label="Remove" onClick={onDelete} danger>
                    <Trash2 />
                </IconButton>
            </header>
            {open && (
                <div className="space-y-4 border-t p-4">
                    {Object.entries(schema.fields).map(([name, spec]) => (
                        <Field
                            key={name}
                            spec={spec}
                            value={block.data[name]}
                            onChange={(v) => onChange({ ...block.data, [name]: v })}
                            library={library}
                            onUploaded={onUploaded}
                        />
                    ))}
                </div>
            )}
        </section>
    );
}

function IconButton({
    label,
    onClick,
    disabled,
    danger,
    children,
}: {
    label: string;
    onClick: () => void;
    disabled?: boolean;
    danger?: boolean;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            title={label}
            aria-label={label}
            disabled={disabled}
            onClick={onClick}
            className={cn(
                'text-muted-foreground hover:bg-muted grid size-8 place-items-center rounded disabled:opacity-30 [&_svg]:size-4',
                danger && 'hover:bg-red-50 hover:text-red-700',
            )}
        >
            {children}
        </button>
    );
}

function Field({
    spec,
    value,
    onChange,
    library,
    onUploaded,
}: {
    spec: FieldSpec;
    value: BlockData[string] | undefined;
    onChange: (v: BlockData[string]) => void;
    library: MediaItem[];
    onUploaded: (m: MediaItem) => void;
}) {
    const id = useId();
    const text = typeof value === 'string' ? value : '';

    switch (spec.kind) {
        case 'text':
            return (
                <div className="grid gap-1.5">
                    <div className="flex items-baseline justify-between gap-2">
                        <Label htmlFor={id}>{spec.label}</Label>
                        <span className={cn('text-xs tabular-nums', text.length > spec.max ? 'text-red-600' : 'text-muted-foreground')}>
                            {text.length}/{spec.max}
                        </span>
                    </div>
                    {spec.long ? (
                        <textarea
                            id={id}
                            value={text}
                            maxLength={spec.max}
                            rows={3}
                            onChange={(e) => onChange(e.target.value)}
                            className="border-input bg-background focus-visible:ring-ring/50 min-h-20 rounded-md border px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px]"
                        />
                    ) : (
                        <Input id={id} value={text} maxLength={spec.max} onChange={(e) => onChange(e.target.value)} />
                    )}
                    {spec.hint && <p className="text-muted-foreground text-xs">{spec.hint}</p>}
                </div>
            );
        case 'url':
            return (
                <div className="grid gap-1.5">
                    <Label htmlFor={id}>{spec.label}</Label>
                    <Input id={id} value={text} onChange={(e) => onChange(e.target.value.trim())} placeholder="/join" inputMode="url" />
                    {spec.hint && <p className="text-muted-foreground text-xs">{spec.hint}</p>}
                </div>
            );
        case 'html':
            return (
                <div className="grid gap-1.5">
                    <Label>{spec.label}</Label>
                    <RichTextEditor value={text} onChange={onChange} label={spec.label} />
                </div>
            );
        case 'image':
            return (
                <div className="grid gap-1.5">
                    <Label>{spec.label}</Label>
                    <div className="max-w-sm">
                        <MediaPicker value={text} onChange={onChange} library={library} onUploaded={onUploaded} label={spec.label} />
                    </div>
                </div>
            );
        case 'choice':
            return (
                <div className="grid gap-1.5">
                    <Label htmlFor={id}>{spec.label}</Label>
                    <select
                        id={id}
                        value={text || spec.options[0].value}
                        onChange={(e) => onChange(e.target.value)}
                        className="border-input bg-background h-9 rounded-md border px-3 text-sm shadow-xs"
                    >
                        {spec.options.map((o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </select>
                </div>
            );
        case 'list': {
            const list = Array.isArray(value) ? value : [];
            const set = (next: Record<string, string>[]) => onChange(next);
            return (
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">
                        {spec.label}{' '}
                        <span className="text-muted-foreground font-normal">
                            ({list.length}/{spec.max})
                        </span>
                    </legend>
                    {list.map((item, i) => (
                        <div key={i} className="bg-muted/40 rounded-md border p-3">
                            <div className="mb-2 flex items-center gap-1">
                                <span className="text-muted-foreground text-xs font-semibold capitalize">
                                    {spec.itemLabel} {i + 1}
                                </span>
                                <span className="ml-auto flex">
                                    <IconButton label="Move up" disabled={i === 0} onClick={() => set(arrayMove(list, i, i - 1))}>
                                        <ArrowUp />
                                    </IconButton>
                                    <IconButton label="Move down" disabled={i === list.length - 1} onClick={() => set(arrayMove(list, i, i + 1))}>
                                        <ArrowDown />
                                    </IconButton>
                                    <IconButton label={`Remove ${spec.itemLabel}`} danger onClick={() => set(list.filter((_, j) => j !== i))}>
                                        <Trash2 />
                                    </IconButton>
                                </span>
                            </div>
                            <div className="grid gap-3">
                                {Object.entries(spec.item).map(([name, f]) => (
                                    <Field
                                        key={name}
                                        spec={f}
                                        value={item[name]}
                                        onChange={(v) => set(list.map((it, j) => (j === i ? { ...it, [name]: typeof v === 'string' ? v : '' } : it)))}
                                        library={library}
                                        onUploaded={onUploaded}
                                    />
                                ))}
                            </div>
                        </div>
                    ))}
                    {list.length < spec.max && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="justify-self-start"
                            onClick={() => set([...list, emptyItem(spec)])}
                        >
                            <Plus /> Add {spec.itemLabel}
                        </Button>
                    )}
                </fieldset>
            );
        }
    }
}
