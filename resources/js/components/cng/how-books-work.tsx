import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { BellRing, BookOpen, CalendarClock, Package, Settings2, Unlock } from 'lucide-react';

/** The auto-ship terms, built on the server from the live comp plan (AutoshipTerms). */
export interface AutoshipTerms {
    version: string;
    priceCents: number;
    shippingUsCents: number;
    shippingInternationalCents: number;
    cycleDays: number;
    reminderDays: number;
    retryDays: number[];
}

/**
 * Sprint 24c · "How Books & auto-ship work": the same four parts and timeline on join step 4,
 * the Books page and the help centre, so members read one consistent explanation.
 */
export function HowBooksWork({ terms, className, compact = false }: { terms: AutoshipTerms; className?: string; compact?: boolean }) {
    const price = formatCents(terms.priceCents);
    const parts = [
        {
            icon: Package,
            title: __('What you get'),
            text: __('One Books Package: a printed book, made to order and shipped to your address.'),
        },
        {
            icon: CalendarClock,
            title: __("When you're charged"),
            text: __('One-time: charged once. Auto-ship: :price plus shipping and tax on day 1 of every :days-day cycle, until you cancel.', {
                price,
                days: terms.cycleDays,
            }),
        },
        {
            icon: Unlock,
            title: __('What it unlocks'),
            text: __('Any Books purchase keeps you active for that cycle. Auto-ship also unlocks clothing earnings.'),
        },
        {
            icon: Settings2,
            title: __('How to change it'),
            text: __('Skip a month, move the date, change card or address, or cancel online any time in Books & auto-ship.'),
        },
    ];

    const timeline = [
        { icon: BookOpen, when: __('Today'), what: __('First book charged and sent to print') },
        { icon: BellRing, when: __(':days days before', { days: terms.reminderDays }), what: __('We email you a reminder') },
        { icon: CalendarClock, when: __('Day :days', { days: terms.cycleDays }), what: __('Next cycle starts: auto-ship book charged') },
        {
            icon: Settings2,
            when: __('If declined'),
            what: __('We retry after :days days and tell you each time', { days: terms.retryDays.join(' & ') }),
        },
    ];

    return (
        <section aria-labelledby="how-books-work" className={cn('bg-card grid gap-4 rounded-xl border p-4', className)}>
            <h2 id="how-books-work" className="text-sm font-semibold">
                {__('How Books & auto-ship work')}
            </h2>
            <dl className={cn('grid gap-3', !compact && 'sm:grid-cols-2')}>
                {parts.map((p) => (
                    <div key={p.title} className="flex gap-2.5">
                        <p.icon className="mt-0.5 size-4 shrink-0 text-[#990000]" aria-hidden />
                        <div>
                            <dt className="text-sm font-medium">{p.title}</dt>
                            <dd className="text-muted-foreground text-sm">{p.text}</dd>
                        </div>
                    </div>
                ))}
            </dl>
            <ol className="grid gap-2 border-t pt-3 sm:grid-cols-4" aria-label={__('Auto-ship timeline')}>
                {timeline.map((t, i) => (
                    <li key={i} className="flex gap-2 sm:flex-col sm:gap-1">
                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-[#990000]/10 text-[#990000]">
                            <t.icon className="size-3.5" aria-hidden />
                        </span>
                        <span className="text-xs">
                            <span className="block font-semibold">{t.when}</span>
                            <span className="text-muted-foreground">{t.what}</span>
                        </span>
                    </li>
                ))}
            </ol>
        </section>
    );
}

/** The consent box, with the renewal terms right next to it (California auto-renewal rules). */
export function AutoshipConsent({
    terms,
    checked,
    onChange,
    error,
    firstCharge,
}: {
    terms: AutoshipTerms;
    checked: boolean;
    onChange: (v: boolean) => void;
    error?: string;
    firstCharge: string;
}) {
    return (
        <div className="grid gap-1">
            <label className={cn('flex items-start gap-2 rounded-lg border p-3 text-sm', error && 'border-red-500')}>
                <input type="checkbox" name="autoship_terms" className="mt-1" checked={checked} onChange={(e) => onChange(e.target.checked)} />
                <span>
                    <span className="font-medium">{__('I agree to the auto-ship terms')}</span>
                    <span className="text-muted-foreground block">
                        {__(
                            'I authorise CNG to charge my card :price plus shipping and any sales tax every :days days, starting :first, until I cancel. I can skip or cancel online at any time in Books & auto-ship; cancelling before a charge date stops that charge. I will get an email :reminder days before each charge and a confirmation to keep.',
                            { price: formatCents(terms.priceCents), days: terms.cycleDays, first: firstCharge, reminder: terms.reminderDays },
                        )}
                    </span>
                </span>
            </label>
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
}

/** Sprint 24d · Checkout attestation (inventory-loading safeguard). Wording TO BE CONFIRMED by counsel. */
export function PurchaseAttestation({ checked, onChange, error }: { checked: boolean; onChange: (v: boolean) => void; error?: string }) {
    return (
        <div className="grid gap-1">
            <label className={cn('flex items-start gap-2 text-sm', error && 'text-red-700')}>
                <input type="checkbox" name="attest_personal_use" className="mt-1" checked={checked} onChange={(e) => onChange(e.target.checked)} />
                <span>
                    {__("This book is for my own use. I'm not buying it only to qualify for commissions or a rank, and I won't stockpile books.")}
                </span>
            </label>
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
}
