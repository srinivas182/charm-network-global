import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { formatDate } from '@/types/commerce';
import { Head } from '@inertiajs/react';
import { Copy, Download, Mail, MessageCircle, MessageSquare, Share2 } from 'lucide-react';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';

interface Props {
    link: string;
    shopLink: string;
    messages: { key: string; label: string; text: string }[];
    totals: { visits: number; joins: number; active: number };
    weekly: { week: string; visits: number; joins: number }[];
}

/** Share your link: QR code, ready-made messages and the results of sharing. */
export default function Share({ link, shopLink, messages, totals, weekly }: Props) {
    const [which, setWhich] = useState<'join' | 'shop'>('join');
    const [pick, setPick] = useState(messages[0]?.key ?? '');
    const [qr, setQr] = useState('');
    const [copied, setCopied] = useState<string | null>(null);
    const url = which === 'join' ? link : shopLink;
    const message = messages.find((m) => m.key === pick)?.text.replaceAll(link, url) ?? url;
    const canNativeShare = typeof navigator !== 'undefined' && 'share' in navigator;
    const most = Math.max(1, ...weekly.map((w) => w.visits));

    useEffect(() => {
        QRCode.toDataURL(url, { width: 480, margin: 2, color: { dark: '#231F20', light: '#ffffff' } }).then(setQr);
        setCopied(null); // a different link or message: "Copied" no longer applies (test observation)
    }, [url]);
    useEffect(() => setCopied((c) => (c === 'message' ? null : c)), [pick]);

    const copy = async (text: string, what: string) => {
        await navigator.clipboard.writeText(text);
        setCopied(what);
        window.setTimeout(() => setCopied((c) => (c === what ? null : c)), 2500);
    };

    const enc = encodeURIComponent(message);

    return (
        <AppLayout breadcrumbs={[{ title: __('Share'), href: '/share' }]}>
            <Head title={__('Share your link')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Share your link')}</h1>
                    <p className="text-muted-foreground text-sm">{__('Everyone who joins or shops through your link is placed in your team.')}</p>
                    <p className="text-sm">
                        <a href="/website" className="text-primary font-medium underline underline-offset-4">
                            {__('Build your own website')}
                        </a>{' '}
                        · {__('A personal website on your link, ready in two minutes.')}
                    </p>
                    <p className="text-sm">
                        {__('Talking about earnings? Always share what members actually earn:')}{' '}
                        <a href="/income-disclosure" target="_blank" rel="noreferrer" className="text-primary underline underline-offset-4">
                            {__('Income Disclosure Statement')}
                        </a>
                    </p>
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    {[
                        [__('Link visits'), totals.visits, 'last 30 days'],
                        [__('Joined'), totals.joins, 'last 30 days'],
                        [__('Active on your first level'), totals.active, 'now'],
                    ].map(([label, n, hint]) => (
                        <Card key={label as string}>
                            <CardHeader className="pb-2">
                                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{label}</CardDescription>
                                <CardTitle className="text-2xl">{n}</CardTitle>
                                <p className="text-muted-foreground text-xs">{hint}</p>
                            </CardHeader>
                        </Card>
                    ))}
                </div>

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
                    <Card>
                        <CardHeader>
                            <div className="flex gap-2" role="radiogroup" aria-label={__('Which link')}>
                                {(
                                    [
                                        ['join', __('Join link')],
                                        ['shop', __('Clothing shop link')],
                                    ] as const
                                ).map(([k, label]) => (
                                    <Button
                                        key={k}
                                        size="sm"
                                        role="radio"
                                        aria-checked={which === k}
                                        variant={which === k ? 'default' : 'outline'}
                                        className={cn(which === k && 'bg-[#990000] hover:bg-[#7a0000]')}
                                        onClick={() => setWhich(k)}
                                    >
                                        {label}
                                    </Button>
                                ))}
                            </div>
                            <CardTitle className="pt-2 text-base break-all">{url}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid justify-items-center gap-3">
                            {qr && <img src={qr} alt={__('QR code for :url', { url: url })} className="size-60 rounded-lg border" />}
                            <p className="text-muted-foreground text-center text-xs">
                                {__('Show this on your phone or print it on a flyer. Scanning opens your link.')}
                            </p>
                            <div className="flex flex-wrap justify-center gap-2">
                                <Button variant="outline" onClick={() => copy(url, 'link')}>
                                    <Copy className="size-4" /> {copied === 'link' ? __('Copied') : __('Copy link')}
                                </Button>
                                {qr && (
                                    <Button asChild variant="outline">
                                        <a href={qr} download={which === 'join' ? 'cng-join-qr.png' : 'cng-shop-qr.png'}>
                                            <Download className="size-4" /> {__('Download QR')}
                                        </a>
                                    </Button>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Send a message')}</CardTitle>
                            <CardDescription>
                                {__('Pick a message, edit it in your app if you like, and send it to people you know.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            <div className="flex flex-wrap gap-2" role="radiogroup" aria-label={__('Message')}>
                                {messages.map((m) => (
                                    <Button
                                        key={m.key}
                                        size="sm"
                                        role="radio"
                                        aria-checked={pick === m.key}
                                        variant={pick === m.key ? 'secondary' : 'ghost'}
                                        onClick={() => setPick(m.key)}
                                    >
                                        {__(m.label)}
                                    </Button>
                                ))}
                            </div>
                            <p className="bg-muted rounded-md p-3 text-sm whitespace-pre-wrap">{message}</p>
                            <div className="flex flex-wrap gap-2">
                                <Button asChild className="bg-[#25D366] text-black hover:bg-[#1ebe5a]">
                                    <a href={`https://wa.me/?text=${enc}`} target="_blank" rel="noopener noreferrer">
                                        <MessageCircle className="size-4" /> {__('WhatsApp')}
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a href={`sms:?&body=${enc}`}>
                                        <MessageSquare className="size-4" /> {__('Text message')}
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a href={`mailto:?subject=${encodeURIComponent('Have a look at Charm Network Global')}&body=${enc}`}>
                                        <Mail className="size-4" /> {__('Email')}
                                    </a>
                                </Button>
                                {canNativeShare && (
                                    <Button variant="outline" onClick={() => navigator.share({ text: message }).catch(() => undefined)}>
                                        <Share2 className="size-4" /> {__('More…')}
                                    </Button>
                                )}
                                <Button variant="ghost" onClick={() => copy(message, 'message')}>
                                    <Copy className="size-4" /> {copied === 'message' ? __('Copied') : __('Copy message')}
                                </Button>
                            </div>
                            <p className="text-muted-foreground text-xs">
                                {__('Please only message people you know, and never promise earnings or income: results vary from member to member.')}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{__('Visits and joins by week')}</CardTitle>
                        <CardDescription>
                            {__('Counted when someone opens your join link (we keep only the count, nothing about the visitor).')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <table className="w-full text-sm">
                            <caption className="sr-only">{__('Visits and joins per week, last 8 weeks')}</caption>
                            <thead>
                                <tr className="text-muted-foreground text-left text-xs">
                                    <th scope="col" className="py-1 font-medium">
                                        {__('Week of')}
                                    </th>
                                    <th scope="col" className="py-1 font-medium">
                                        {__('Visits')}
                                    </th>
                                    <th scope="col" className="w-16 py-1 text-right font-medium">
                                        {__('Joined')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {weekly.map((w) => (
                                    <tr key={w.week} className="border-t">
                                        <td className="py-1.5 whitespace-nowrap">{formatDate(w.week)}</td>
                                        <td className="w-full py-1.5">
                                            <div className="flex items-center gap-2">
                                                <div
                                                    className="h-2 rounded-full bg-[#990000]/70"
                                                    style={{ width: `${(w.visits / most) * 80}%` }}
                                                    aria-hidden
                                                />
                                                <span>{w.visits}</span>
                                            </div>
                                        </td>
                                        <td className="py-1.5 text-right">{w.joins}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
