import JoinLayout from '@/components/cng/join-layout';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import { formatDate } from '@/types/commerce';
import { Link } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useState } from 'react';

/** D1 · Done — member ID and personal links. */
export default function JoinDone({
    memberId,
    link,
    shopLink,
    autoshipOn,
}: {
    memberId: number;
    link: string;
    shopLink: string;
    autoshipOn: string | null;
}) {
    const [copied, setCopied] = useState<string | null>(null);

    const copy = async (value: string) => {
        await navigator.clipboard.writeText(value);
        setCopied(value);
    };

    return (
        <JoinLayout
            step={5}
            title={__('Welcome to Charm Network Global')}
            description={__('Your member ID is :memberId. Please confirm your email from the message we just sent.', { memberId: memberId })}
        >
            <div className="grid gap-4">
                <div className="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                    <p className="font-semibold">{__('Payment approved — you are active.')}</p>
                    <p>
                        {__('Your first book is on its way to print, and your 30-day cycle starts today.')}
                        {autoshipOn
                            ? __(' Your next Books auto-ship is on :autoshipOn.', { autoshipOn: formatDate(autoshipOn) })
                            : ' Buy a Books Package in each cycle to stay active.'}
                    </p>
                </div>
                {[
                    { label: __('Your personal link'), value: link },
                    { label: __('Your clothing shop link'), value: shopLink },
                ].map((item) => (
                    <div key={__(item.label)} className="flex flex-col gap-2 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="min-w-0">
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{__(item.label)}</p>
                            <p className="truncate font-semibold">{item.value}</p>
                        </div>
                        <Button variant="outline" onClick={() => copy(item.value)}>
                            {copied === item.value ? <Check className="size-4" /> : <Copy className="size-4" />}
                            {copied === item.value ? __('Copied') : __('Copy')}
                        </Button>
                    </div>
                ))}
                <div className="rounded-lg bg-amber-50 p-4 text-sm text-amber-900">
                    <strong>{__('Next step:')}</strong>{' '}
                    {__('your first Books Package activates your membership. Checkout opens here as soon as card payments are connected.')}
                </div>
                <Button asChild size="lg">
                    <Link href="/dashboard">{__('Go to my back office')}</Link>
                </Button>
            </div>
        </JoinLayout>
    );
}
