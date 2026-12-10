import { Label } from '@/components/ui/label';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type CardResult, type PaymentConfig } from '@/types/commerce';
import { Lock } from 'lucide-react';
import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react';

interface CollectResponse {
    token: string;
    card?: { number?: string; exp?: string; type?: string };
}

interface CollectJs {
    configure: (options: Record<string, unknown>) => void;
    startPaymentRequest: () => void;
}

interface StripeCardElement {
    mount: (selector: string) => void;
    destroy: () => void;
    on: (event: 'change' | 'ready', handler: (e: { error?: { message: string } }) => void) => void;
}

interface StripeJs {
    elements: () => { create: (type: 'card', options?: Record<string, unknown>) => StripeCardElement };
    createPaymentMethod: (options: { type: 'card'; card: StripeCardElement }) => Promise<{
        paymentMethod?: { id: string; card?: { brand?: string; last4?: string; exp_month?: number; exp_year?: number } };
        error?: { message: string };
    }>;
}

declare global {
    interface Window {
        CollectJS?: CollectJs;
        Stripe?: (key: string) => StripeJs;
    }
}

export interface CardFieldsHandle {
    /** Turns what the member typed into a one-time token. Never returns the card number. */
    tokenize: () => Promise<CardResult>;
}

interface Props {
    /** The chosen gateway and its public key; gateway "test" = test card form (outside production, before keys are saved). */
    payment: PaymentConfig;
    error?: string;
}

const SCRIPT_URL = 'https://secure.nmi.com/token/Collect.js';
const STRIPE_URL = 'https://js.stripe.com/v3/';

const testCards = [
    { token: 'fake-ok', label: 'Test card — approved', last4: '4242' },
    { token: 'fake-decline', label: 'Test card — declined', last4: '0002' },
    { token: 'fake-vault-decline', label: 'Test card — approved now, declines on renewal', last4: '0341' },
];

/**
 * Card entry. With NMI, the number, expiry and CVV boxes are secure fields hosted by NMI
 * (Collect.js); with Stripe, a Stripe Elements card box. Either way card numbers never touch
 * CNG's servers. Before keys are saved, outside production, a test card picker stands in.
 */
const CardFields = forwardRef<CardFieldsHandle, Props>(function CardFields({ payment, error }, ref) {
    const tokenizationKey = payment.gateway === 'nmi' ? payment.publicKey : null;
    const stripeKey = payment.gateway === 'stripe' ? payment.publicKey : null;
    const stripe = useRef<{ js: StripeJs; card: StripeCardElement } | null>(null);
    const pending = useRef<{ resolve: (r: CardResult) => void; reject: (e: Error) => void } | null>(null);
    const [ready, setReady] = useState(false);
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [testCard, setTestCard] = useState(testCards[0].token);

    useEffect(() => {
        if (!tokenizationKey) {
            return;
        }

        const configure = () => {
            window.CollectJS?.configure({
                variant: 'inline',
                styleSniffer: true,
                fields: {
                    ccnumber: { selector: '#cng-ccnumber', placeholder: '0000 0000 0000 0000' },
                    ccexp: { selector: '#cng-ccexp', placeholder: 'MM / YY' },
                    cvv: { display: 'show', selector: '#cng-cvv', placeholder: 'CVV' },
                },
                fieldsAvailableCallback: () => setReady(true),
                validationCallback: (field: string, valid: boolean, message: string) =>
                    setFieldErrors((e) => ({ ...e, [field]: valid ? '' : message })),
                timeoutDuration: 15000,
                timeoutCallback: () => pending.current?.reject(new Error(__('The card check timed out. Please try again.'))),
                callback: (response: CollectResponse) => {
                    const number = response.card?.number ?? '';
                    const exp = response.card?.exp ?? '';
                    pending.current?.resolve({
                        token: response.token,
                        brand: response.card?.type ?? null,
                        last4: number.length >= 4 ? number.slice(-4) : null,
                        expiry: exp.length === 4 ? `${exp.slice(0, 2)}/${exp.slice(2)}` : null,
                    });
                    pending.current = null;
                },
            });
        };

        const existing = document.querySelector<HTMLScriptElement>(`script[src="${SCRIPT_URL}"]`);

        if (existing && window.CollectJS) {
            configure();

            return;
        }

        const script = existing ?? document.createElement('script');
        script.src = SCRIPT_URL;
        script.dataset.tokenizationKey = tokenizationKey;
        script.addEventListener('load', configure);

        if (!existing) {
            document.head.appendChild(script);
        }

        return () => script.removeEventListener('load', configure);
    }, [tokenizationKey]);

    useEffect(() => {
        if (!stripeKey) {
            return;
        }

        let card: StripeCardElement | null = null;
        const mount = () => {
            if (!window.Stripe) {
                return;
            }
            const js = window.Stripe(stripeKey);
            card = js.elements().create('card', { hidePostalCode: true, style: { base: { fontSize: '16px' } } });
            card.mount('#cng-stripe-card');
            card.on('ready', () => setReady(true));
            card.on('change', (e) => setFieldErrors({ card: e.error?.message ?? '' }));
            stripe.current = { js, card };
        };

        const existing = document.querySelector<HTMLScriptElement>(`script[src="${STRIPE_URL}"]`);

        if (existing && window.Stripe) {
            mount();
        } else {
            const script = existing ?? document.createElement('script');
            script.src = STRIPE_URL;
            script.addEventListener('load', mount);
            if (!existing) {
                document.head.appendChild(script);
            }
        }

        return () => {
            card?.destroy();
            stripe.current = null;
        };
    }, [stripeKey]);

    useImperativeHandle(ref, () => ({
        tokenize: async () => {
            if (stripeKey) {
                if (!stripe.current || !ready) {
                    throw new Error(__('The secure card form is still loading. Please wait a moment.'));
                }
                const r = await stripe.current.js.createPaymentMethod({ type: 'card', card: stripe.current.card });
                if (r.error || !r.paymentMethod) {
                    throw new Error(r.error?.message ?? __('Please check your card details.'));
                }
                const c = r.paymentMethod.card;

                return {
                    token: r.paymentMethod.id,
                    brand: c?.brand ?? null,
                    last4: c?.last4 ?? null,
                    expiry: c?.exp_month && c?.exp_year ? `${String(c.exp_month).padStart(2, '0')}/${String(c.exp_year).slice(-2)}` : null,
                };
            }

            if (!tokenizationKey) {
                const card = testCards.find((c) => c.token === testCard) ?? testCards[0];

                return Promise.resolve({ token: card.token, brand: 'visa', last4: card.last4, expiry: '12/30' });
            }

            if (!window.CollectJS || !ready) {
                return Promise.reject(new Error(__('The secure card form is still loading. Please wait a moment.')));
            }

            return new Promise<CardResult>((resolve, reject) => {
                pending.current = { resolve, reject };
                window.CollectJS?.startPaymentRequest();
            });
        },
    }));

    if (stripeKey) {
        return (
            <div className="grid gap-1.5">
                <Label htmlFor="cng-stripe-card">{__('Card')}</Label>
                <div id="cng-stripe-card" className="border-input bg-background rounded-md border px-3 py-3" />
                {fieldErrors.card && <p className="text-sm text-red-600">{fieldErrors.card}</p>}
                <p className={cn('text-muted-foreground flex items-center gap-1.5 text-xs', !ready && 'animate-pulse')}>
                    <Lock className="size-3.5" />{' '}
                    {ready ? __('Secure card field by Stripe. Your card number never reaches CNG.') : __('Loading secure card field…')}
                </p>
                {error && <p className="text-sm text-red-600">{error}</p>}
            </div>
        );
    }

    if (!tokenizationKey) {
        return (
            <fieldset className="grid gap-2 rounded-lg border border-dashed border-amber-400 bg-amber-50 p-4 text-amber-950">
                <legend className="px-1 text-sm font-semibold">{__('Test mode — no real card is charged')}</legend>
                <p className="text-xs">{__('Card payments are not connected yet. An administrator adds the NMI keys under Integrations.')}</p>
                {testCards.map((card) => (
                    <label key={card.token} className="flex items-center gap-2 text-sm">
                        <input type="radio" name="test-card" checked={testCard === card.token} onChange={() => setTestCard(card.token)} />
                        {__(card.label)} (•••• {card.last4})
                    </label>
                ))}
                {error && <p className="text-sm text-red-700">{error}</p>}
            </fieldset>
        );
    }

    const box = 'border-input bg-background h-10 rounded-md border px-3 py-2 [&_iframe]:h-6 [&_iframe]:w-full';

    return (
        <div className="grid gap-3">
            <div className="grid gap-1.5">
                <Label htmlFor="cng-ccnumber">{__('Card number')}</Label>
                <div id="cng-ccnumber" className={box} />
                {fieldErrors.ccnumber && <p className="text-sm text-red-600">{fieldErrors.ccnumber}</p>}
            </div>
            <div className="grid grid-cols-2 gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="cng-ccexp">{__('Expiry')}</Label>
                    <div id="cng-ccexp" className={box} />
                    {fieldErrors.ccexp && <p className="text-sm text-red-600">{fieldErrors.ccexp}</p>}
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="cng-cvv">{__('Security code')}</Label>
                    <div id="cng-cvv" className={box} />
                    {fieldErrors.cvv && <p className="text-sm text-red-600">{fieldErrors.cvv}</p>}
                </div>
            </div>
            <p className={cn('text-muted-foreground flex items-center gap-1.5 text-xs', !ready && 'animate-pulse')}>
                <Lock className="size-3.5" />{' '}
                {ready ? __('Secure card fields by NMI. Your card number never reaches CNG.') : __('Loading secure card fields…')}
            </p>
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
});

export default CardFields;
