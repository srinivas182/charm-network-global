import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { __ } from '@/lib/i18n';
import { currentSubscription, disablePush, enablePush, pushSupported } from '@/lib/pwa';
import { router } from '@inertiajs/react';
import { Bell, Smartphone } from 'lucide-react';
import { useEffect, useState } from 'react';

type Ch = 'email' | 'sms' | 'push';

export interface AlertChoicesData {
    types: Record<string, { label: string; hint: string; email: boolean; sms: boolean; push: boolean; required: boolean }>;
    texts: boolean;
    phoneVerified: boolean;
    textsWording: string;
    push: boolean;
    vapidKey: string | null;
}

/** D13 · how each alert reaches the member. Every alert also appears under the bell. */
export default function AlertChoices({ data, error }: { data: AlertChoicesData; error?: string }) {
    const channels: [Ch, string][] = [
        ['email', __('Email')],
        ['sms', __('Text')],
        ...(data.push ? ([['push', __('Phone notification')]] as [Ch, string][]) : []),
    ];
    const [device, setDevice] = useState<'unknown' | 'on' | 'off' | 'blocked' | 'unsupported'>('unknown');
    const [busy, setBusy] = useState(false);
    const [pushError, setPushError] = useState<string | null>(null);

    useEffect(() => {
        if (!data.push) {
            return;
        }
        if (!pushSupported()) {
            setDevice('unsupported');
            return;
        }
        if (Notification.permission === 'denied') {
            setDevice('blocked');
            return;
        }
        currentSubscription().then((s) => setDevice(s ? 'on' : 'off'));
    }, [data.push]);

    const toggleDevice = async () => {
        setBusy(true);
        setPushError(null);
        try {
            if (device === 'on') {
                await disablePush();
                setDevice('off');
            } else if (data.vapidKey) {
                setDevice((await enablePush(data.vapidKey)) ? 'on' : Notification.permission === 'denied' ? 'blocked' : 'off');
            }
        } catch {
            setPushError(__('Could not change notifications on this device. Please try again.'));
        } finally {
            setBusy(false);
        }
    };

    const set = (type: string, channel: Ch, on: boolean) => router.post('/alerts/preference', { type, channel, on }, { preserveScroll: true });

    return (
        <Card id="alerts">
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <Bell className="size-4" aria-hidden /> {__('Alerts')}
                </CardTitle>
                <CardDescription>
                    {__(
                        'Every alert shows under the bell at the top of the page. Choose which ones also reach you by email, text, or phone notification.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3">
                    <div className="grid max-w-2xl gap-1">
                        <p className="font-medium">
                            {__('Account texts')} {data.texts ? 'are on' : 'are off'}
                        </p>
                        <p className="text-muted-foreground text-xs">{data.textsWording}</p>
                        {!data.phoneVerified && (
                            <p className="text-xs text-amber-800">{__('Verify your mobile number in Settings → Profile first.')}</p>
                        )}
                    </div>
                    <Button
                        size="sm"
                        variant={data.texts ? 'outline' : 'default'}
                        disabled={!data.texts && !data.phoneVerified}
                        onClick={() => router.post('/alerts/texts', { on: !data.texts }, { preserveScroll: true })}
                    >
                        {data.texts ? __('Turn texts off') : __('Turn texts on')}
                    </Button>
                </div>
                {data.push && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3">
                        <div className="grid max-w-2xl gap-1">
                            <p className="flex items-center gap-2 font-medium">
                                <Smartphone className="size-4" aria-hidden />
                                {__('Phone notifications on this device')} {device === 'on' ? 'are on' : 'are off'}
                            </p>
                            <p className="text-muted-foreground text-xs">
                                {device === 'unsupported'
                                    ? __(
                                          'This browser cannot show notifications. On iPhone, add CNG to your Home Screen first, then open it from there.',
                                      )
                                    : device === 'blocked'
                                      ? __('Notifications are blocked for this site. Allow them in your browser or phone settings, then come back.')
                                      : __('Turn on for each phone or computer you use. Choose below which alerts send a notification.')}
                            </p>
                            {pushError && (
                                <p className="text-xs text-red-700" role="alert">
                                    {pushError}
                                </p>
                            )}
                        </div>
                        <Button
                            size="sm"
                            className="min-h-11"
                            variant={device === 'on' ? 'outline' : 'default'}
                            disabled={busy || device === 'unsupported' || device === 'blocked' || device === 'unknown'}
                            onClick={toggleDevice}
                        >
                            {device === 'on' ? __('Turn off on this device') : __('Turn on')}
                        </Button>
                    </div>
                )}
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <caption className="sr-only">{__('How each alert reaches you')}</caption>
                        <thead>
                            <tr className="text-muted-foreground text-left text-xs">
                                <th scope="col" className="py-2 font-medium">
                                    {__('Alert')}
                                </th>
                                {channels.map(([c, label]) => (
                                    <th key={c} scope="col" className="w-24 py-2 text-center font-medium">
                                        {label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {Object.entries(data.types).map(([type, t]) => (
                                <tr key={type} className="border-t">
                                    <th scope="row" className="py-2 pr-3 text-left font-normal">
                                        <span className="font-medium">{__(t.label)}</span>
                                        <span className="text-muted-foreground block text-xs">
                                            {t.required ? __(':hint Always emailed.', { hint: __(t.hint) }) : t.hint}
                                        </span>
                                    </th>
                                    {channels.map(([c, label]) => {
                                        const locked = (c === 'email' && t.required) || (c === 'sms' && !data.texts);

                                        return (
                                            <td key={c} className="py-2 text-center">
                                                <input
                                                    type="checkbox"
                                                    className="size-4 accent-[#990000]"
                                                    checked={t[c]}
                                                    disabled={locked}
                                                    aria-label={`${label} for ${__(t.label)}`}
                                                    onChange={(e) => set(type, c, e.target.checked)}
                                                />
                                            </td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <InputError message={error} />
            </CardContent>
        </Card>
    );
}
