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
    support: string;
    descriptor: string | null;
    noticeBusinessDays: number;
    cancelUrl: string;
}

/**
 * Sprint 24c · "How Books & auto-ship work": the same four parts and timeline on join step 4,
 * the Books page and the help center, so members read one consistent explanation.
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
            text: __(
                'One Books purchase in each 30-day cycle, one-time or auto-ship, keeps you active and opens clothing earnings. Auto-ship is optional.',
            ),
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
                    <span className="font-medium">{__('Yes, enroll me in an optional recurring auto-ship.')}</span>
                    <span className="text-muted-foreground block">
                        {__(
                            'I authorize Charm Network Global to charge my card :price (plus applicable taxes and shipping) every :days days, starting :first, for one Books Package. I understand that auto-ship is completely voluntary and not required to participate, earn commissions, or advance in rank. It continues automatically until I cancel, and I can skip, change, or cancel at any time before my next charge with one click in Books & auto-ship, or by contacting :support at least :notice business days before my scheduled charge. I will get an email :reminder days before each charge and a confirmation to keep.',
                            {
                                price: formatCents(terms.priceCents),
                                days: terms.cycleDays,
                                first: firstCharge,
                                support: terms.support,
                                notice: terms.noticeBusinessDays,
                                reminder: terms.reminderDays,
                            },
                        )}
                    </span>
                </span>
            </label>
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
}

/**
 * Sprint 25b · Box 1: CNG's Customer Verification & Auto-Ship Certification (23 Dec 2026). A promise
 * that a genuine retail customer has been arranged before the purchase; it does not change pay.
 */
export function PurchaseAttestation({ checked, onChange, error }: { checked: boolean; onChange: (v: boolean) => void; error?: string }) {
    return (
        <div className="grid gap-1">
            <label className={cn('flex items-start gap-2 rounded-lg border p-3 text-sm', error && 'border-red-500 text-red-700')}>
                <input
                    type="checkbox"
                    name="certify_retail_customer"
                    className="mt-1"
                    checked={checked}
                    onChange={(e) => onChange(e.target.checked)}
                />
                <span>
                    <span className="font-medium">{__('Customer Verification & Auto-Ship Certification')}</span>
                    <span className="text-muted-foreground block">
                        {__(
                            'I certify that I have at least one genuine, non-distributor retail customer arranged to purchase products from me before placing this order or activating an auto-ship. I understand that:',
                        )}
                    </span>
                    <ol className="text-muted-foreground mt-1 list-decimal space-y-0.5 pl-5">
                        <li>
                            {__(
                                'FTC guidelines prohibit buying inventory or enrolling in auto-ship solely to qualify for bonuses, rank advancement, or commissions.',
                            )}
                        </li>
                        <li>{__('My eligibility for compensation on this transaction rests on this certification being true.')}</li>
                        <li>
                            {__(
                                'If I choose auto-ship, I authorize the recurring charges described above until I cancel, and I may cancel or change it any time before my next billing date.',
                            )}
                        </li>
                    </ol>
                </span>
            </label>
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
}
