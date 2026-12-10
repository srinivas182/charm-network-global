import CodeInput from '@/components/cng/code-input';
import DevCodeHint from '@/components/cng/dev-code-hint';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { __ } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

/** First sign-in without a verified phone: add one, then confirm it by SMS code. */
export default function TwoFactorSetup({ codeSentTo, devCode }: { codeSentTo: string | null; devCode: string | null }) {
    const phoneForm = useForm({ phone: '' });
    const codeForm = useForm({ code: '' });

    const send: FormEventHandler = (e) => {
        e.preventDefault();
        phoneForm.post('/two-factor/setup/send', { preserveScroll: true });
    };

    const verify: FormEventHandler = (e) => {
        e.preventDefault();
        codeForm.post('/two-factor/setup/verify');
    };

    return (
        <AuthLayout
            title={__('Add your mobile number')}
            description={__('Every Charm Network Global account signs in with a password and a code sent to your phone.')}
        >
            <Head title={__('Add your phone')} />
            <form onSubmit={send} className="grid gap-3">
                <Label htmlFor="phone">{__('Mobile number')}</Label>
                <Input
                    id="phone"
                    type="tel"
                    autoComplete="tel"
                    placeholder="+1 555 123 4567"
                    value={phoneForm.data.phone}
                    onChange={(e) => phoneForm.setData('phone', e.target.value)}
                />
                <InputError message={phoneForm.errors.phone} />
                <Button type="submit" variant={codeSentTo ? 'outline' : 'default'} disabled={phoneForm.processing}>
                    {phoneForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                    {codeSentTo ? __('Send a new code') : __('Text me a code')}
                </Button>
            </form>
            {codeSentTo && (
                <form onSubmit={verify} className="mt-6 grid gap-4 border-t pt-6">
                    <p className="text-sm">
                        {__('Code sent to')} <strong>{codeSentTo}</strong>.
                    </p>
                    <DevCodeHint code={devCode} />
                    <CodeInput value={codeForm.data.code} onChange={(v) => codeForm.setData('code', v)} />
                    <InputError message={codeForm.errors.code} />
                    <Button type="submit" disabled={codeForm.processing || codeForm.data.code.length !== 6}>
                        {__('Verify and sign in')}
                    </Button>
                </form>
            )}
        </AuthLayout>
    );
}
