import JoinLayout from '@/components/cng/join-layout';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import { __ } from '@/lib/i18n';
import { type SponsorSummary } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

type AccountForm = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    username: string;
};

/** D1 · Step 1 — account details and an optional friendly link name. */
export default function JoinAccount({ sponsor }: { sponsor: SponsorSummary }) {
    const { flash } = usePage<{ flash: { status: string | null } }>().props;
    const { data, setData, post, processing, errors } = useForm<AccountForm>({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        username: '',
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
            {flash.status && <p className="mb-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{flash.status}</p>}
            <form onSubmit={submit} className="grid gap-5">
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
                <div className="grid gap-5 sm:grid-cols-2">
                    <div className="grid gap-2">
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
                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">{__('Confirm password')}</Label>
                        <PasswordInput
                            id="password_confirmation"
                            autoComplete="new-password"
                            required
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                        />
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
        </JoinLayout>
    );
}
