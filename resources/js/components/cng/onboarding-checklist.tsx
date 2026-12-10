import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { CheckCircle2, ChevronRight, Circle, Clock } from 'lucide-react';

export interface ChecklistStep {
    key: string;
    label: string;
    hint: string;
    done: boolean;
    waiting: boolean;
    href: string;
}

/** "What to do next": the getting-started steps, with the next one highlighted. Hidden once all are done. */
export default function OnboardingChecklist({ steps }: { steps: ChecklistStep[] }) {
    const done = steps.filter((s) => s.done).length;

    if (done === steps.length) {
        return null;
    }

    const next = steps.find((s) => !s.done && !s.waiting);

    return (
        <Card>
            <CardHeader className="pb-3">
                <div className="flex items-center justify-between gap-3">
                    <CardTitle className="text-base">{__('What to do next')}</CardTitle>
                    <span className="text-muted-foreground text-sm">
                        {done} {__('of')} {steps.length} {__('done')}
                    </span>
                </div>
                <div
                    className="bg-muted h-2 overflow-hidden rounded-full"
                    role="progressbar"
                    aria-label={__('Getting started')}
                    aria-valuemin={0}
                    aria-valuemax={steps.length}
                    aria-valuenow={done}
                >
                    <div className="h-full rounded-full bg-[#0F7B6C]" style={{ width: `${(done / steps.length) * 100}%` }} />
                </div>
                <CardDescription>{__('A few steps to get you set up and paid.')}</CardDescription>
            </CardHeader>
            <CardContent>
                <ol className="grid gap-1">
                    {steps.map((s) => (
                        <li key={s.key}>
                            <Link
                                href={s.href}
                                className={cn(
                                    'hover:bg-muted flex items-center gap-3 rounded-md px-2 py-2 text-sm',
                                    s === next && 'bg-emerald-50 ring-1 ring-emerald-200 hover:bg-emerald-100',
                                )}
                            >
                                {s.done ? (
                                    <CheckCircle2 className="size-5 shrink-0 text-emerald-600" aria-hidden />
                                ) : s.waiting ? (
                                    <Clock className="size-5 shrink-0 text-sky-600" aria-hidden />
                                ) : (
                                    <Circle className="text-muted-foreground size-5 shrink-0" aria-hidden />
                                )}
                                <span className="grid flex-1">
                                    <span className={cn('font-medium', s.done && 'text-muted-foreground line-through')}>
                                        {__(s.label)}
                                        <span className="sr-only">{s.done ? ' (done)' : s.waiting ? ' (waiting for review)' : ''}</span>
                                    </span>
                                    {!s.done && (
                                        <span className="text-muted-foreground text-xs">
                                            {s.waiting ? __('Submitted, waiting for review.') : s.hint}
                                        </span>
                                    )}
                                </span>
                                {!s.done && <ChevronRight className="text-muted-foreground size-4" aria-hidden />}
                            </Link>
                        </li>
                    ))}
                </ol>
            </CardContent>
        </Card>
    );
}
