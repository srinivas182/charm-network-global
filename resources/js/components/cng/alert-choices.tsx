import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { router } from '@inertiajs/react';
import { Bell } from 'lucide-react';

type Ch = 'email' | 'sms' | 'push';

export interface AlertChoicesData {
    types: Record<string, { label: string; hint: string; email: boolean; sms: boolean; push: boolean; required: boolean }>;
    texts: boolean;
    phoneVerified: boolean;
    textsWording: string;
    push: boolean;
}

/** D13 · how each alert reaches the member. Every alert also appears under the bell. */
export default function AlertChoices({ data, error }: { data: AlertChoicesData; error?: string }) {
    const channels: [Ch, string][] = [
        ['email', 'Email'],
        ['sms', 'Text'],
        ...(data.push ? ([['push', 'Phone notification']] as [Ch, string][]) : []),
    ];
    const set = (type: string, channel: Ch, on: boolean) => router.post('/alerts/preference', { type, channel, on }, { preserveScroll: true });

    return (
        <Card id="alerts">
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <Bell className="size-4" aria-hidden /> Alerts
                </CardTitle>
                <CardDescription>
                    Every alert shows under the bell at the top of the page. Choose which ones also reach you by email or text.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3">
                    <div className="grid max-w-2xl gap-1">
                        <p className="font-medium">Account texts {data.texts ? 'are on' : 'are off'}</p>
                        <p className="text-muted-foreground text-xs">{data.textsWording}</p>
                        {!data.phoneVerified && <p className="text-xs text-amber-800">Verify your mobile number in Settings → Profile first.</p>}
                    </div>
                    <Button
                        size="sm"
                        variant={data.texts ? 'outline' : 'default'}
                        disabled={!data.texts && !data.phoneVerified}
                        onClick={() => router.post('/alerts/texts', { on: !data.texts }, { preserveScroll: true })}
                    >
                        {data.texts ? 'Turn texts off' : 'Turn texts on'}
                    </Button>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <caption className="sr-only">How each alert reaches you</caption>
                        <thead>
                            <tr className="text-muted-foreground text-left text-xs">
                                <th scope="col" className="py-2 font-medium">
                                    Alert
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
                                        <span className="font-medium">{t.label}</span>
                                        <span className="text-muted-foreground block text-xs">
                                            {t.required ? `${t.hint} Always emailed.` : t.hint}
                                        </span>
                                    </th>
                                    {channels.map(([c, label]) => {
                                        const locked = (c === 'email' && t.required) || (c === 'sms' && !data.texts);

                                        return (
                                            <td key={c} className="py-2 text-center">
                                                <input
                                                    type="checkbox"
                                                    className="size-4 accent-[#0F7B6C]"
                                                    checked={t[c]}
                                                    disabled={locked}
                                                    aria-label={`${label} for ${t.label}`}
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
