import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type CommissionLine, formatDateTime } from '@/types/commerce';
import { BookOpen, ChevronDown, Lock, RotateCcw, Shirt, SkipForward, Wallet } from 'lucide-react';
import { useState } from 'react';

const kindMeta = {
    books: { icon: BookOpen, label: 'Books' },
    clothing: { icon: Shirt, label: 'Clothing' },
    skipped: { icon: SkipForward, label: 'Not paid' },
    reversal: { icon: RotateCcw, label: 'Reversed' },
    fee: { icon: Wallet, label: 'Annual fee' },
} as const;

/** A ledger line with a "Why this amount?" panel: buyer, order, level, rule, deflation, plan, release. */
export default function CommissionLineRow({ line, showMember = false }: { line: CommissionLine; showMember?: boolean }) {
    const [open, setOpen] = useState(false);
    const meta = kindMeta[line.kind];
    const deflated = line.grossCents !== line.netCents && (line.kind === 'books' || line.kind === 'clothing');

    return (
        <li className="py-2.5">
            <button className="flex w-full items-start gap-3 text-left" onClick={() => setOpen((o) => !o)} aria-expanded={open}>
                <meta.icon className={cn('mt-0.5 size-4 shrink-0', line.kind === 'skipped' ? 'text-amber-600' : 'text-muted-foreground')} />
                <span className="min-w-0 flex-1">
                    <span className="block text-sm font-medium">
                        {__(meta.label)}
                        {line.level && __(' · Level :level', { level: line.level })}
                        {line.buyer && (
                            <span className="text-muted-foreground font-normal">
                                {' '}
                                {__('· from')} {line.buyer.name} ({line.buyer.id})
                            </span>
                        )}
                        {showMember && line.memberName && (
                            <span className="text-muted-foreground font-normal">
                                {' '}
                                {__('· to')} {line.memberName} ({line.memberId})
                            </span>
                        )}
                    </span>
                    <span className="text-muted-foreground block truncate text-xs">{line.rule}</span>
                </span>
                <span className="text-right">
                    <span
                        className={cn(
                            'block text-sm font-semibold tabular-nums',
                            line.netCents < 0 && 'text-red-700',
                            line.kind === 'skipped' && 'text-muted-foreground',
                        )}
                    >
                        {formatCents(line.netCents)}
                    </span>
                    <span className="text-muted-foreground flex items-center justify-end gap-1 text-xs">
                        {line.held && line.netCents > 0 && <Lock className="size-3" />}
                        {line.held && line.netCents > 0
                            ? __('releases :date', { date: formatDateTime(line.releaseAt).split(',').slice(0, 2).join(',') })
                            : formatDateTime(line.earnedAt).split(',').slice(0, 2).join(',')}
                    </span>
                </span>
                <ChevronDown className={cn('text-muted-foreground mt-0.5 size-4 shrink-0 transition', open && 'rotate-180')} />
            </button>
            {open && (
                <dl className="bg-muted/40 mt-2 ml-7 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-lg p-3 text-xs">
                    <dt className="text-muted-foreground">{__('Why this amount?')}</dt>
                    <dd>{line.rule}</dd>
                    {line.sourceRef && (
                        <>
                            <dt className="text-muted-foreground">{__('Order')}</dt>
                            <dd className="font-mono">{line.sourceRef}</dd>
                        </>
                    )}
                    {line.depth !== null && (
                        <>
                            <dt className="text-muted-foreground">{__('Place in tree')}</dt>
                            <dd>
                                {line.depth} {__('step')}
                                {line.depth === 1 ? '' : 's'} {__('up from the buyer')}
                                {line.level !== null &&
                                    line.depth !== line.level &&
                                    __(' (paid as Level :level after compression)', { level: line.level })}
                            </dd>
                        </>
                    )}
                    <dt className="text-muted-foreground">{__('Before deflation')}</dt>
                    <dd className="tabular-nums">{formatCents(line.grossCents)}</dd>
                    {deflated && (
                        <>
                            <dt className="text-muted-foreground">{__('After deflation')}</dt>
                            <dd className="tabular-nums">
                                {formatCents(line.netCents)} {__('(Levels 2–5 only; Level 1 is never deflated)')}
                            </dd>
                        </>
                    )}
                    <dt className="text-muted-foreground">{__('Earned')}</dt>
                    <dd>{formatDateTime(line.earnedAt)}</dd>
                    {/* A reversal (refund, cancellation, chargeback) is not "released": it takes the money back. */}
                    {line.netCents < 0 ? (
                        <>
                            <dt className="text-muted-foreground">{__('Taken back')}</dt>
                            <dd>
                                {line.held
                                    ? __('From the amount on hold, so it is never paid out')
                                    : __('From your available balance on :date', { date: formatDateTime(line.earnedAt) })}
                            </dd>
                        </>
                    ) : (
                        <>
                            <dt className="text-muted-foreground">{__('Released')}</dt>
                            <dd>
                                {line.held
                                    ? __(':releaseAt (13 days after the purchase)', { releaseAt: formatDateTime(line.releaseAt) })
                                    : formatDateTime(line.releaseAt)}
                            </dd>
                        </>
                    )}
                    <dt className="text-muted-foreground">{__('Plan')}</dt>
                    <dd>{line.planVersion}</dd>
                </dl>
            )}
        </li>
    );
}
