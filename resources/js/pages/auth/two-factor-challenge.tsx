import CodeInput from '@/components/cng/code-input';
import DevCodeHint from '@/components/cng/dev-code-hint';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

interface Props {
    maskedPhone: string;
    resendIn: number;
    devCode: string | null;
}

/** A0 / D2 · Step 2 of sign-in — SMS code, or a recovery code. */
export default function TwoFactorChallenge({ maskedPhone, resendIn, devCode }: Props) {
    const { flash } = usePage<{ flash: { status: string | null } }>().props;
    const [useRecovery, setUseRecovery] = useState(false);
    const waitSeconds = flash.status?.startsWith('wait:') ? Number(flash.status.split(':')[1]) : null;
    const [countdown, setCountdown] = useState(waitSeconds ?? resendIn);
    const { data, setData, post, processing, errors } = useForm({ code: '', recovery_code: '', trust_device: false });

    useEffect(() => {
        if (countdown <= 0) return;
        const t = setTimeout(() => setCountdown((c) => c - 1), 1000);
        return () => clearTimeout(t);
    }, [countdown]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/two-factor');
    };

    const resend = () => {
        router.post('/two-factor/resend', {}, { preserveScroll: true, onSuccess: () => setCountdown(resendIn) });
    };

    return (
        <AuthLayout title="Enter your SMS code" description={`We sent a 6-digit code to ${maskedPhone}. It expires in 10 minutes.`}>
            <Head title="SMS code" />
            <form onSubmit={submit} className="grid gap-5">
                <DevCodeHint code={devCode} />
                {useRecovery ? (
                    <div className="grid gap-2">
                        <Label htmlFor="recovery_code">Recovery code</Label>
                        <Input
                            id="recovery_code"
                            autoFocus
                            placeholder="XXXX-XXXX"
                            value={data.recovery_code}
                            onChange={(e) => setData('recovery_code', e.target.value.toUpperCase())}
                        />
                        <InputError message={errors.recovery_code} />
                    </div>
                ) : (
                    <>
                        <CodeInput value={data.code} onChange={(v) => setData('code', v)} />
                        <InputError message={errors.code} />
                    </>
                )}

                <label className="flex items-center gap-3 text-sm">
                    <Checkbox checked={data.trust_device} onCheckedChange={(c) => setData('trust_device', c === true)} />
                    Trust this device for 30 days
                </label>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    Verify and sign in
                </Button>

                <div className="text-muted-foreground flex flex-wrap justify-center gap-x-4 gap-y-2 text-sm">
                    {!useRecovery && (
                        <button
                            type="button"
                            className="underline underline-offset-4 disabled:no-underline disabled:opacity-60"
                            onClick={resend}
                            disabled={countdown > 0}
                        >
                            {countdown > 0 ? `Resend code in 0:${String(countdown).padStart(2, '0')}` : 'Resend code'}
                        </button>
                    )}
                    <button type="button" className="underline underline-offset-4" onClick={() => setUseRecovery((v) => !v)}>
                        {useRecovery ? 'Use an SMS code instead' : 'Use a recovery code'}
                    </button>
                </div>
                {flash.status === 'code-sent' && (
                    <p className="text-center text-sm text-emerald-700">Code sent. It can take a few seconds to arrive.</p>
                )}
                {waitSeconds !== null && (
                    <p className="text-center text-sm text-amber-800">
                        We texted you a code less than a minute ago. Use that code, or resend when the timer ends.
                    </p>
                )}
            </form>
        </AuthLayout>
    );
}
