import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { FlaskConical, ShieldCheck } from 'lucide-react';

export type PayoutMode = 'test' | 'sandbox' | 'live' | 'off';

/**
 * Sprint 28a · tells members and staff which money they are looking at: test (simulated), the provider's
 * sandbox (no real money), or live (nothing shown). Shown on Wallet & payouts and the test wallet.
 */
export default function PayoutModeBadge({ mode, provider, className }: { mode: PayoutMode; provider: string; className?: string }) {
    if (mode === 'live' || mode === 'off') return null;
    const test = mode === 'test';

    return (
        <div
            role="status"
            className={cn(
                'flex items-start gap-3 rounded-2xl border p-3 text-sm',
                test
                    ? 'border-violet-200 bg-violet-50 text-violet-950 dark:border-violet-900 dark:bg-violet-950/40 dark:text-violet-100'
                    : 'border-sky-200 bg-sky-50 text-sky-950 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100',
                className,
            )}
        >
            <span className={cn('grid size-8 shrink-0 place-items-center rounded-lg text-white', test ? 'bg-violet-600' : 'bg-sky-600')} aria-hidden>
                {test ? <FlaskConical className="size-4" /> : <ShieldCheck className="size-4" />}
            </span>
            <span>
                <span className="font-semibold">{test ? __('Test mode') : __(':provider sandbox', { provider })}</span>
                <span className="block opacity-90">
                    {test
                        ? __('Payouts and the :provider wallet are simulated so you can try the whole flow. No real money moves.', { provider })
                        : __('Connected to the :provider sandbox. Payouts use test money only.', { provider })}
                </span>
            </span>
        </div>
    );
}
