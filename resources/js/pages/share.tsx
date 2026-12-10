import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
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
        QRCode.toDataURL(url, { width: 480, margin: 2, color: { dark: '#0b3d36', light: '#ffffff' } }).then(setQr);
    }, [url]);

    const copy = async (text: string, what: string) => {
        await navigator.clipboard.writeText(text);
        setCopied(what);
    };

    const enc = encodeURIComponent(message);

    return (
        <AppLayout breadcrumbs={[{ title: 'Share', href: '/share' }]}>
            <Head title="Share your link" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Share your link</h1>
                    <p className="text-muted-foreground text-sm">Everyone who joins or shops through your link is placed in your team.</p>
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    {[
                        ['Link visits', totals.visits, 'last 30 days'],
                        ['Joined', totals.joins, 'last 30 days'],
                        ['Active on your first level', totals.active, 'now'],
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
                            <div className="flex gap-2" role="radiogroup" aria-label="Which link">
                                {(
                                    [
                                        ['join', 'Join link'],
                                        ['shop', 'Clothing shop link'],
                                    ] as const
                                ).map(([k, label]) => (
                                    <Button
                                        key={k}
                                        size="sm"
                                        role="radio"
                                        aria-checked={which === k}
                                        variant={which === k ? 'default' : 'outline'}
                                        className={cn(which === k && 'bg-[#0F7B6C] hover:bg-[#0c6a5d]')}
                                        onClick={() => setWhich(k)}
                                    >
                                        {label}
                                    </Button>
                                ))}
                            </div>
                            <CardTitle className="pt-2 text-base break-all">{url}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid justify-items-center gap-3">
                            {qr && <img src={qr} alt={`QR code for ${url}`} className="size-60 rounded-lg border" />}
                            <p className="text-muted-foreground text-center text-xs">
                                Show this on your phone or print it on a flyer. Scanning opens your link.
                            </p>
                            <div className="flex flex-wrap justify-center gap-2">
                                <Button variant="outline" onClick={() => copy(url, 'link')}>
                                    <Copy className="size-4" /> {copied === 'link' ? 'Copied' : 'Copy link'}
                                </Button>
                                {qr && (
                                    <Button asChild variant="outline">
                                        <a href={qr} download={which === 'join' ? 'cng-join-qr.png' : 'cng-shop-qr.png'}>
                                            <Download className="size-4" /> Download QR
                                        </a>
                                    </Button>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Send a message</CardTitle>
                            <CardDescription>Pick a message, edit it in your app if you like, and send it to people you know.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Message">
                                {messages.map((m) => (
                                    <Button
                                        key={m.key}
                                        size="sm"
                                        role="radio"
                                        aria-checked={pick === m.key}
                                        variant={pick === m.key ? 'secondary' : 'ghost'}
                                        onClick={() => setPick(m.key)}
                                    >
                                        {m.label}
                                    </Button>
                                ))}
                            </div>
                            <p className="bg-muted rounded-md p-3 text-sm whitespace-pre-wrap">{message}</p>
                            <div className="flex flex-wrap gap-2">
                                <Button asChild className="bg-[#25D366] text-black hover:bg-[#1ebe5a]">
                                    <a href={`https://wa.me/?text=${enc}`} target="_blank" rel="noopener noreferrer">
                                        <MessageCircle className="size-4" /> WhatsApp
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a href={`sms:?&body=${enc}`}>
                                        <MessageSquare className="size-4" /> Text message
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a href={`mailto:?subject=${encodeURIComponent('Have a look at Charm Network Global')}&body=${enc}`}>
                                        <Mail className="size-4" /> Email
                                    </a>
                                </Button>
                                {canNativeShare && (
                                    <Button variant="outline" onClick={() => navigator.share({ text: message }).catch(() => undefined)}>
                                        <Share2 className="size-4" /> More…
                                    </Button>
                                )}
                                <Button variant="ghost" onClick={() => copy(message, 'message')}>
                                    <Copy className="size-4" /> {copied === 'message' ? 'Copied' : 'Copy message'}
                                </Button>
                            </div>
                            <p className="text-muted-foreground text-xs">
                                Please only message people you know, and never promise earnings or income: results vary from member to member.
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Visits and joins by week</CardTitle>
                        <CardDescription>
                            Counted when someone opens your join link (we keep only the count, nothing about the visitor).
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <table className="w-full text-sm">
                            <caption className="sr-only">Visits and joins per week, last 8 weeks</caption>
                            <thead>
                                <tr className="text-muted-foreground text-left text-xs">
                                    <th scope="col" className="py-1 font-medium">
                                        Week of
                                    </th>
                                    <th scope="col" className="py-1 font-medium">
                                        Visits
                                    </th>
                                    <th scope="col" className="w-16 py-1 text-right font-medium">
                                        Joined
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
                                                    className="h-2 rounded-full bg-[#0F7B6C]/70"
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
