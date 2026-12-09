import JoinLayout from '@/components/cng/join-layout';
import { Button } from '@/components/ui/button';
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
            title="Welcome to Charm Network Global"
            description={`Your member ID is ${memberId}. Please confirm your email from the message we just sent.`}
        >
            <div className="grid gap-4">
                <div className="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                    <p className="font-semibold">Payment approved — you are active.</p>
                    <p>
                        Your first book is on its way to print, and your 30-day cycle starts today.
                        {autoshipOn
                            ? ` Your next Books auto-ship is on ${formatDate(autoshipOn)}.`
                            : ' Buy a Books Package in each cycle to stay active.'}
                    </p>
                </div>
                {[
                    { label: 'Your personal link', value: link },
                    { label: 'Your clothing shop link', value: shopLink },
                ].map((item) => (
                    <div key={item.label} className="flex flex-col gap-2 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="min-w-0">
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{item.label}</p>
                            <p className="truncate font-semibold">{item.value}</p>
                        </div>
                        <Button variant="outline" onClick={() => copy(item.value)}>
                            {copied === item.value ? <Check className="size-4" /> : <Copy className="size-4" />}
                            {copied === item.value ? 'Copied' : 'Copy'}
                        </Button>
                    </div>
                ))}
                <div className="rounded-lg bg-amber-50 p-4 text-sm text-amber-900">
                    <strong>Next step:</strong> your first Books Package activates your membership. Checkout opens here as soon as card payments are
                    connected.
                </div>
                <Button asChild size="lg">
                    <Link href="/dashboard">Go to my back office</Link>
                </Button>
            </div>
        </JoinLayout>
    );
}
