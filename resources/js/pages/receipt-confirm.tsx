import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { __ } from '@/lib/i18n';
import { formatDate } from '@/types/commerce';
import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, ShieldAlert } from 'lucide-react';

interface Props {
    token: string;
    state: 'open' | 'invalid' | 'verified' | 'disputed' | 'unconfirmed' | 'awaiting' | 'thanks_yes' | 'thanks_no';
    sale: { soldOn: string; customer: string; product: string; amount: string; member: string | null } | null;
}

/** Sprint 25c · A retail customer confirms (or denies) a sale recorded on an Honesty Receipt. */
export default function ReceiptConfirm({ token, state, sale }: Props) {
    const form = useForm({ answer: '' });
    const send = (answer: 'yes' | 'no') => {
        form.transform(() => ({ answer }));
        form.post(`/receipt/${token}`);
    };

    if (state === 'thanks_yes' || state === 'thanks_no' || state !== 'open' || sale === null) {
        const [title, text] =
            state === 'thanks_yes'
                ? [__('Thank you'), __('You confirmed the purchase. There is nothing else to do.')]
                : state === 'thanks_no'
                  ? [__('Thank you for telling us'), __('Our compliance team will look into this sale. You do not need to do anything else.')]
                  : state === 'verified' || state === 'disputed'
                    ? [__('Already answered'), __('This receipt has already been answered. Thank you.')]
                    : [__('This link has expired'), __('The link is no longer valid. If something is wrong, contact Charm Network Global support.')];

        return (
            <AuthLayout title={title} description={text}>
                <Head title={title} />
                <div className="flex justify-center">
                    {state === 'thanks_no' ? (
                        <ShieldAlert className="size-10 text-amber-600" aria-hidden />
                    ) : (
                        <CheckCircle2 className="size-10 text-emerald-600" aria-hidden />
                    )}
                </div>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout
            title={__('Did you make this purchase?')}
            description={__('A Charm Network Global distributor recorded this sale to you. Please confirm it with one click.')}
        >
            <Head title={__('Confirm your purchase')} />
            <dl className="grid gap-2 rounded-lg border p-4 text-sm">
                {(
                    [
                        [__('Customer'), sale.customer],
                        [__('Date'), formatDate(sale.soldOn)],
                        [__('Product'), sale.product],
                        [__('Amount'), sale.amount],
                        [__('Sold by'), sale.member ?? '—'],
                    ] as const
                ).map(([k, v]) => (
                    <div key={k} className="flex justify-between gap-4">
                        <dt className="text-muted-foreground">{k}</dt>
                        <dd className="text-right font-medium">{v}</dd>
                    </div>
                ))}
            </dl>
            <div className="grid gap-2 sm:grid-cols-2">
                <Button className="min-h-11 bg-emerald-700 hover:bg-emerald-800" disabled={form.processing} onClick={() => send('yes')}>
                    {__('Yes, I made this purchase')}
                </Button>
                <Button variant="outline" className="min-h-11" disabled={form.processing} onClick={() => send('no')}>
                    {__('No, I did not')}
                </Button>
            </div>
        </AuthLayout>
    );
}
