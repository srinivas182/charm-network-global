import JoinLayout from '@/components/cng/join-layout';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type Prices, type SponsorSummary } from '@/types';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

type PlanForm = {
    annual_plan: 'lump_sum' | 'instalments' | 'monthly';
    distributor_agreement: boolean;
    cancellation_right: boolean;
    income_disclosure: boolean;
    age_18: boolean;
    sms_consent: boolean;
    country_terms: boolean;
    marketing_sms: boolean;
    marketing_email: boolean;
};

const agreements: { key: keyof PlanForm; label: string; required: boolean; link?: { href: string; text: string } }[] = [
    { key: 'distributor_agreement', label: 'I accept the Policies & Procedures and the Independent Distributor Agreement.', required: true },
    { key: 'cancellation_right', label: 'I understand I can cancel within 3 business days for a full refund.', required: true },
    {
        key: 'income_disclosure',
        label: 'I have read the Income Disclosure Statement.',
        required: true,
        link: { href: '/income-disclosure', text: 'Read what members actually earn' },
    },
    { key: 'age_18', label: 'I confirm I am 18 or older.', required: true },
    { key: 'sms_consent', label: 'Send me account texts by SMS. Reply STOP to opt out. (Optional)', required: false },
    {
        key: 'marketing_sms',
        label: 'Text me news, offers, and team updates. Automated texts; consent is not a condition of purchase; message and data rates may apply. Reply STOP to opt out. (Optional)',
        required: false,
    },
    { key: 'marketing_email', label: 'Email me news, offers, and team updates. Unsubscribe any time. (Optional)', required: false },
];

/** D1 · Step 3 — annual membership plan and agreements. */
export default function JoinPlan({
    sponsor,
    prices,
    country,
}: {
    sponsor: SponsorSummary;
    prices: Prices;
    country: { code: string; name: string; terms: string | null };
}) {
    const { data, setData, post, processing, errors } = useForm<PlanForm>({
        annual_plan: 'lump_sum',
        distributor_agreement: false,
        cancellation_right: false,
        income_disclosure: false,
        age_18: false,
        sms_consent: false,
        country_terms: false,
        marketing_sms: false,
        marketing_email: false,
    });

    const instalmentTotal = prices.join_fee_cents + prices.instalment_cents * prices.instalments;
    const saving = instalmentTotal - prices.lump_sum_cents;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/join/plan');
    };

    const options = [
        {
            value: 'lump_sum' as const,
            title: __('Pay once'),
            price: formatCents(prices.lump_sum_cents),
            note: __('per year · save :saving', { saving: formatCents(saving) }),
        },
        {
            value: 'instalments' as const,
            title: __('Pay in installments'),
            price: formatCents(instalmentTotal),
            note: __('per year · :join_fee_cents today + :instalments × :instalment_cents', {
                join_fee_cents: formatCents(prices.join_fee_cents),
                instalments: prices.instalments,
                instalment_cents: formatCents(prices.instalment_cents),
            }),
        },
        // Sprint 29e · monthly membership, once CNG has set the amount.
        ...(prices.monthly_cents
            ? [
                  {
                      value: 'monthly' as const,
                      title: __('Pay monthly'),
                      price: formatCents(prices.monthly_cents),
                      note: __('per month · taken from your commissions first, then your card'),
                  },
              ]
            : []),
    ];

    return (
        <JoinLayout
            step={3}
            title={__('Choose your annual membership')}
            description={__('Membership covers your back office and personal links. It never earns commission for anyone.')}
            sponsor={sponsor}
            aside={
                <div className="bg-card rounded-xl border p-5 text-sm">
                    <p className="font-semibold">{__('Next: your Books Package')}</p>
                    <p className="text-muted-foreground mt-1">
                        {formatCents(prices.books_cents)} {__('for one book, monthly auto-ship or one-time. Shipping')}{' '}
                        {formatCents(prices.shipping_us_cents)} {__('US ·')} {formatCents(prices.shipping_international_cents)} {__('international.')}
                    </p>
                </div>
            }
        >
            <form onSubmit={submit} className="grid gap-6">
                <fieldset className={cn('grid gap-3', options.length > 2 ? 'sm:grid-cols-3' : 'sm:grid-cols-2')}>
                    <legend className="sr-only">{__('Annual membership plan')}</legend>
                    {options.map((o) => (
                        <label
                            key={o.value}
                            className={cn(
                                'cursor-pointer rounded-xl border-2 p-4 transition-colors',
                                data.annual_plan === o.value ? 'border-primary bg-primary/5' : 'border-border hover:border-primary/40',
                            )}
                        >
                            <input
                                type="radio"
                                name="annual_plan"
                                value={o.value}
                                checked={data.annual_plan === o.value}
                                onChange={() => setData('annual_plan', o.value)}
                                className="sr-only"
                            />
                            <span className="block font-semibold">{__(o.title)}</span>
                            <span className="mt-1 block text-2xl font-bold tabular-nums">{o.price}</span>
                            <span className="text-muted-foreground block text-sm">{o.note}</span>
                        </label>
                    ))}
                </fieldset>
                <InputError message={errors.annual_plan} />

                <fieldset className="grid gap-3">
                    <legend className="mb-1 font-semibold">{__('Agreements')}</legend>
                    {agreements.map((a) => (
                        <div key={a.key}>
                            <label className="flex items-start gap-3 text-sm">
                                <Checkbox
                                    checked={data[a.key] as boolean}
                                    onCheckedChange={(checked) => setData(a.key, checked === true)}
                                    className="mt-0.5"
                                    aria-required={a.required}
                                />
                                <span>{__(a.label)}</span>
                            </label>
                            {a.link && (
                                <a
                                    href={a.link.href}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="text-primary mt-1 ml-7 inline-block text-sm underline underline-offset-4"
                                >
                                    {__(a.link.text)}
                                </a>
                            )}
                            <InputError message={errors[a.key]} className="mt-1 ml-7" />
                        </div>
                    ))}
                    {country.terms && (
                        <div>
                            <div className="bg-muted/50 mb-2 max-h-40 overflow-y-auto rounded-md border p-3 text-sm whitespace-pre-line">
                                {country.terms}
                            </div>
                            <label className="flex items-start gap-3 text-sm">
                                <Checkbox
                                    checked={data.country_terms}
                                    onCheckedChange={(checked) => setData('country_terms', checked === true)}
                                    className="mt-0.5"
                                    aria-required
                                />
                                <span>{__('I accept the additional terms for members in :country.', { country: country.name })}</span>
                            </label>
                            <InputError message={errors.country_terms} className="mt-1 ml-7" />
                        </div>
                    )}
                </fieldset>

                <Button type="submit" size="lg" disabled={processing}>
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    {__('Continue to Books & payment')}
                </Button>
            </form>
        </JoinLayout>
    );
}
