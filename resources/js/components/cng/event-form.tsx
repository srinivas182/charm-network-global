import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

/** The form to create an event, used by leaders (D22) and staff (A22). */
export default function EventForm({ action, inPerson = true, translate = true }: { action: string; inPerson?: boolean; translate?: boolean }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const t = (s: string) => (translate ? __(s) : s);
    const [f, setF] = useState({
        title: '',
        description: '',
        kind: 'online',
        meeting_url: '',
        address: '',
        when: '',
        minutes: '60',
        capacity: '',
        language: 'en',
    });
    const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value });
    const [busy, setBusy] = useState(false);
    const submit = () => {
        if (busy) return;
        setBusy(true);
        router.post(
            action,
            {
                ...f,
                starts_at: f.when ? new Date(f.when).toISOString() : '',
                minutes: Number(f.minutes) || 60,
                capacity: f.capacity === '' ? null : Number(f.capacity),
            },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    return (
        <div className="grid gap-3">
            <label className="grid gap-1 text-sm font-medium">
                {t('Title')}
                <Input maxLength={120} value={f.title} onChange={set('title')} />
            </label>
            <label className="grid gap-1 text-sm font-medium">
                {t('What it is about')}
                <textarea className="rounded-md border px-3 py-2" rows={4} maxLength={4000} value={f.description} onChange={set('description')} />
            </label>
            <div className="grid gap-3 sm:grid-cols-3">
                <label className="grid gap-1 text-sm font-medium">
                    {t('Where')}
                    <select className="rounded-md border px-3 py-2" value={f.kind} onChange={set('kind')}>
                        <option value="online">{t('Online')}</option>
                        {inPerson && <option value="in_person">{t('In person')}</option>}
                    </select>
                </label>
                <label className="grid gap-1 text-sm font-medium">
                    {t('Starts (your time)')}
                    <input type="datetime-local" className="rounded-md border px-3 py-2" value={f.when} onChange={set('when')} />
                </label>
                <label className="grid gap-1 text-sm font-medium">
                    {t('Length (minutes)')}
                    <Input inputMode="numeric" value={f.minutes} onChange={set('minutes')} />
                </label>
            </div>
            {f.kind === 'online' ? (
                <label className="grid gap-1 text-sm font-medium">
                    {t('Meeting link (shown only to people who sign up)')}
                    <Input value={f.meeting_url} onChange={set('meeting_url')} placeholder="https://zoom.us/j/…" />
                </label>
            ) : (
                <label className="grid gap-1 text-sm font-medium">
                    {t('Address')}
                    <Input value={f.address} onChange={set('address')} />
                </label>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="grid gap-1 text-sm font-medium">
                    {t('Places (leave empty for no limit)')}
                    <Input inputMode="numeric" value={f.capacity} onChange={set('capacity')} />
                </label>
                <label className="grid gap-1 text-sm font-medium">
                    {t('Language of the event')}
                    <select className="rounded-md border px-3 py-2" value={f.language} onChange={set('language')}>
                        <option value="en">English</option>
                        <option value="es">Español</option>
                    </select>
                </label>
            </div>
            <InputError message={errors.event} />
            <Button className="w-fit" onClick={submit} disabled={busy}>
                {busy ? t('Creating…') : t('Create event')}
            </Button>
        </div>
    );
}
