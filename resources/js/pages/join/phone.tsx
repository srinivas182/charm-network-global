import CodeInput from '@/components/cng/code-input';
import DevCodeHint from '@/components/cng/dev-code-hint';
import JoinLayout from '@/components/cng/join-layout';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { __ } from '@/lib/i18n';
import { normalisePhone } from '@/lib/phone';
import { type SponsorSummary } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Props {
    sponsor: SponsorSummary;
    codeSentTo: string | null;
    devCode: string | null;
}

/** D1 · Step 2 — verify the mobile number by SMS code. */
export default function JoinPhone({ sponsor, codeSentTo, devCode }: Props) {
    const { flash } = usePage<{ flash: { status: string | null } }>().props;
    const phoneForm = useForm({ phone: '' });
    const codeForm = useForm({ code: '' });

    const sendCode: FormEventHandler = (e) => {
        e.preventDefault();
        if (normalisePhone(phoneForm.data.phone) === null) {
            phoneForm.setError('phone', __('Enter a mobile number like +1 555 123 4567. Other countries: start with + and the country code.'));
            return;
        }
        phoneForm.clearErrors('phone');
        phoneForm.post('/join/phone/send', { preserveScroll: true });
    };

    const verify: FormEventHandler = (e) => {
        e.preventDefault();
        codeForm.post('/join/phone/verify');
    };

    const waiting = flash.status?.startsWith('wait:') ? Number(flash.status.split(':')[1]) : null;

    return (
        <JoinLayout
            step={2}
            title={__('Verify your mobile number')}
            description={__('We text a 6-digit code. Your phone keeps your account and payouts safe.')}
            sponsor={sponsor}
        >
            <form onSubmit={sendCode} className="grid gap-3">
                <Label htmlFor="phone">{__('Mobile number')}</Label>
                <div className="flex flex-col gap-3 sm:flex-row">
                    <Input
                        id="phone"
                        type="tel"
                        inputMode="tel"
                        autoComplete="tel"
                        placeholder="+1 555 123 4567"
                        maxLength={20}
                        value={phoneForm.data.phone}
                        onChange={(e) => phoneForm.setData('phone', e.target.value)}
                        className="h-11"
                        autoFocus={!codeSentTo}
                    />
                    <Button type="submit" variant={codeSentTo ? 'outline' : 'default'} className="h-11" disabled={phoneForm.processing}>
                        {phoneForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                        {codeSentTo ? __('Send a new code') : __('Text me a code')}
                    </Button>
                </div>
                <p className="text-muted-foreground text-xs">
                    {__('US and Canada numbers can be typed without +1. Other countries: include the country code, e.g. +44.')}
                </p>
                <InputError message={phoneForm.errors.phone} />
                {waiting !== null && (
                    <p className="text-sm text-amber-800">
                        {__('Please wait')} {waiting} {__('seconds before asking for another code.')}
                    </p>
                )}
            </form>

            {codeSentTo && (
                <form onSubmit={verify} className="mt-8 grid gap-4 border-t pt-6">
                    <p className="text-sm">
                        {__('We sent a code to')} <strong>{codeSentTo}</strong>
                        {__('. It expires in 10 minutes.')}
                    </p>
                    <DevCodeHint code={devCode} />
                    <CodeInput value={codeForm.data.code} onChange={(v) => codeForm.setData('code', v)} />
                    <InputError message={codeForm.errors.code} />
                    <Button type="submit" size="lg" disabled={codeForm.processing || codeForm.data.code.length !== 6}>
                        {codeForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                        {__('Verify and continue')}
                    </Button>
                </form>
            )}
        </JoinLayout>
    );
}
