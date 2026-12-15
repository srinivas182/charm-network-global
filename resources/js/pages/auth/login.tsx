import { __ } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PasswordInput } from '@/components/ui/password-input';
import AuthLayout from '@/layouts/auth-layout';

type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    // "Too many attempts … in 14 seconds": count down live instead of a fixed number.
    const lockedFor = Number(/(\d+)\s*(seconds|segundos)/.exec(errors.email ?? '')?.[1] ?? 0);
    const [left, setLeft] = useState(0);
    useEffect(() => {
        setLeft(lockedFor);
        if (lockedFor <= 0) return;
        const timer = window.setInterval(() => setLeft((n) => (n <= 1 ? (window.clearInterval(timer), 0) : n - 1)), 1000);
        return () => window.clearInterval(timer);
    }, [lockedFor, errors.email]);
    const emailError =
        lockedFor > 0 ? (left > 0 ? (errors.email ?? '').replace(String(lockedFor), String(left)) : __('You can try again now.')) : errors.email;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout title={__('Sign in')} description={__('Enter your email or member ID and password. We will then text a code to your phone.')}>
            <Head title={__('Log in')} />

            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="email">{__('Email or member ID')}</Label>
                        <Input
                            id="email"
                            type="text"
                            inputMode="email"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="username"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder={__('email@example.com or 3417')}
                        />
                        <InputError message={emailError} />
                    </div>

                    <div className="grid gap-2">
                        <div className="flex items-center">
                            <Label htmlFor="password">{__('Password')}</Label>
                            {canResetPassword && (
                                <TextLink href={route('password.request')} className="ml-auto text-sm" tabIndex={5}>
                                    {__('Forgot password?')}
                                </TextLink>
                            )}
                        </div>
                        <PasswordInput
                            id="password"
                            required
                            tabIndex={2}
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            placeholder={__('Password')}
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="flex items-center space-x-3">
                        <Checkbox id="remember" name="remember" tabIndex={3} />
                        <Label htmlFor="remember">{__('Remember me')}</Label>
                    </div>

                    <Button type="submit" className="mt-4 w-full" tabIndex={4} disabled={processing || left > 0}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        {__('Continue')}
                    </Button>
                </div>

                <div className="text-muted-foreground text-center text-sm">
                    {__('New here?')}{' '}
                    <TextLink href="/join" tabIndex={5}>
                        {__('Join Charm Network Global')}
                    </TextLink>
                </div>
            </form>

            {status && <div className="mb-4 text-center text-sm font-medium text-green-600">{status}</div>}
        </AuthLayout>
    );
}
