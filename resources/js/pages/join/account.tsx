import JoinLayout from '@/components/cng/join-layout';
import SponsorCard from '@/components/cng/sponsor-card';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import { __ } from '@/lib/i18n';
import { type SharedData, type SponsorSummary } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type AccountForm = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    username: string;
    country: string;
};

/** D1 · Step 1 — account details and an optional friendly link name. */
export default function JoinAccount({ sponsor, closedCountries }: { sponsor: SponsorSummary; closedCountries: { code: string; name: string }[] }) {
    const { flash, markets, errors: pageErrors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [waiting, setWaiting] = useState(false);
    const { data, setData, post, processing, errors } = useForm<AccountForm>({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        username: '',
        country: 'US',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/join');
    };

    return (
        <JoinLayout
            step={1}
            title={__('Create your account')}
            description={sponsor.isRoot ? __('You are joining Charm Network Global.') : __('You are joining with :name.', { name: sponsor.name })}
            sponsor={sponsor}
            aside={
                <div className="bg-card rounded-xl border p-5 text-sm">
                    <p className="font-semibold">{__('Your progress is saved')}</p>
                    <p className="text-muted-foreground mt-1">
                        {__('After this step we email you a link, so you can finish on any device within 7 days.')}
                    </p>
                </div>
            }
        >
            {flash.status && <p className="mb-4 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>}
            {waiting ? (
                <Waitlist countries={closedCountries} onBack={() => setWaiting(false)} />
            ) : (
                <form onSubmit={submit} className="grid gap-5">
                    <SponsorCard sponsor={sponsor} error={pageErrors.ref} />
                    <div className="grid gap-2">
                        <Label htmlFor="name">{__('Full name')}</Label>
                        <Input id="name" autoComplete="name" required autoFocus value={data.name} onChange={(e) => setData('name', e.target.value)} />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="email">{__('Email')}</Label>
                        <Input
                            id="email"
                            type="email"
                            autoComplete="email"
                            required
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value.toLowerCase())}
                        />
                        <InputError message={errors.email} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="country">{__('Country you live in')}</Label>
                        <select
                            id="country"
                            autoComplete="country"
                            className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                            value={data.country}
                            onChange={(e) => setData('country', e.target.value)}
                        >
                            {markets.map((m) => (
                                <option key={m.code} value={m.code}>
                                    {m.name}
                                </option>
                            ))}
                        </select>
                        <button
                            type="button"
                            onClick={() => setWaiting(true)}
                            className="text-primary w-fit text-xs font-medium underline underline-offset-4"
                        >
                            {__('My country is not listed')}
                        </button>
                        <InputError message={errors.country} />
                    </div>
                    <div className="grid items-start gap-5 sm:grid-cols-2">
                        <div className="grid content-start gap-2">
                            <Label htmlFor="password">{__('Password')}</Label>
                            <PasswordInput
                                id="password"
                                autoComplete="new-password"
                                required
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                            />
                            <p className="text-muted-foreground text-xs">{__('At least 10 characters, with letters and numbers.')}</p>
                            <InputError message={errors.password} />
                        </div>
                        <div className="grid content-start gap-2">
                            <Label htmlFor="password_confirmation">{__('Confirm password')}</Label>
                            <PasswordInput
                                id="password_confirmation"
                                autoComplete="new-password"
                                required
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                            />
                            {data.password_confirmation !== '' && data.password_confirmation !== data.password && (
                                <InputError message={__('The two passwords do not match yet.')} />
                            )}
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="username">
                            {__('Your link name')} <span className="text-muted-foreground font-normal">{__('(optional)')}</span>
                        </Label>
                        <div className="flex items-center rounded-md border focus-within:ring-2 focus-within:ring-[var(--ring)]">
                            <span className="text-muted-foreground pl-3 text-sm whitespace-nowrap">{__('charmnetworkglobal.com/')}</span>
                            <input
                                id="username"
                                className="h-10 min-w-0 flex-1 bg-transparent pr-3 text-sm outline-none"
                                autoComplete="off"
                                placeholder={__('your-name')}
                                value={data.username}
                                onChange={(e) => setData('username', e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))}
                                aria-describedby="username-help"
                            />
                        </div>
                        <p id="username-help" className="text-muted-foreground text-xs">
                            {__('Easier to share than a number. Chosen once and yours for good. Your ID link always works too.')}
                        </p>
                        <InputError message={errors.username} />
                    </div>
                    <Button type="submit" size="lg" disabled={processing} className="mt-2 w-full sm:w-auto">
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {__('Continue')}
                    </Button>
                    <p className="text-muted-foreground text-sm">
                        {__('Already a member?')} <TextLink href="/login">{__('Sign in')}</TextLink>
                    </p>
                </form>
            )}
        </JoinLayout>
    );
}

/** For countries CNG has not opened: one email when it opens, then the details are deleted. */
function Waitlist({ countries, onBack }: { countries: { code: string; name: string }[]; onBack: () => void }) {
    const form = useForm({ name: '', email: '', country: countries[0]?.code ?? '' });

    return (
        <form
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/join/waitlist', { onSuccess: () => form.reset('name', 'email') });
            }}
        >
            <div className="rounded-lg border bg-amber-50 p-4 text-sm text-amber-950">
                <p className="font-semibold">{__('We are not open in every country yet')}</p>
                <p className="mt-1">
                    {__(
                        'Each country needs its own legal, shipping, and payout checks first. Leave your email and we will send you one message when we open in your country. We use it for nothing else.',
                    )}
                </p>
            </div>
            <div className="grid gap-2">
                <Label htmlFor="w-country">{__('Your country')}</Label>
                <select
                    id="w-country"
                    className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                    value={form.data.country}
                    onChange={(e) => form.setData('country', e.target.value)}
                >
                    {countries.map((c) => (
                        <option key={c.code} value={c.code}>
                            {c.name}
                        </option>
                    ))}
                </select>
                <InputError message={form.errors.country} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="w-name">{__('Full name')}</Label>
                <Input id="w-name" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                <InputError message={form.errors.name} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="w-email">{__('Email')}</Label>
                <Input
                    id="w-email"
                    type="email"
                    required
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value.toLowerCase())}
                />
                <InputError message={form.errors.email} />
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={form.processing}>
                    {__('Tell me when it opens')}
                </Button>
                <Button type="button" variant="ghost" onClick={onBack}>
                    {__('Back')}
                </Button>
            </div>
        </form>
    );
}
