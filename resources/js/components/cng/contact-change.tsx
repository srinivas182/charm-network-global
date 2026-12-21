import SmsConfirm from '@/components/cng/sms-confirm';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { __ } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Sprint 24d · Change email or mobile number, each proven twice: the email with an SMS code (or the
 * password) and then the link sent to the new address; the phone with the password and then the
 * code texted to the new number.
 */
export default function ContactChange({ hasPhone, phone, pendingEmail }: { hasPhone: boolean; phone: string | null; pendingEmail: string | null }) {
    const { auth, errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const endpoint = auth.isAdmin && !auth.member ? '/admin/confirm-code' : '/account/confirm-code';
    const [email, setEmail] = useState('');
    const [emailCode, setEmailCode] = useState('');
    const [emailPassword, setEmailPassword] = useState('');
    const [newPhone, setNewPhone] = useState('');
    const [phonePassword, setPhonePassword] = useState('');
    const [phoneCode, setPhoneCode] = useState('');
    const [busy, setBusy] = useState(false);
    const codeSent = flash?.status === 'phone-code-sent' || flash?.status?.startsWith('wait:');
    const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    return (
        <div className="space-y-6">
            <HeadingSmall
                title={__('Email address')}
                description={__('Your email changes only after you open the link we send to the new address.')}
            />
            <p className="text-sm">
                {__('Current:')} <span className="font-medium">{auth.user.email}</span>
                {pendingEmail && (
                    <span className="text-muted-foreground block text-xs">
                        {__('Waiting for you to open the link sent to :email.', { email: pendingEmail })}
                    </span>
                )}
            </p>
            <div className="grid gap-3">
                <Label htmlFor="new-email">{__('New email address')}</Label>
                <Input id="new-email" type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} />
                <InputError message={errors.email} />
                {hasPhone ? (
                    <SmsConfirm endpoint={endpoint} code={emailCode} onCode={setEmailCode} error={errors.code} />
                ) : (
                    <>
                        <Label htmlFor="email-password">{__('Your password')}</Label>
                        <Input
                            id="email-password"
                            type="password"
                            autoComplete="current-password"
                            value={emailPassword}
                            onChange={(e) => setEmailPassword(e.target.value)}
                        />
                        <InputError message={errors.password} />
                    </>
                )}
                <Button
                    className="w-fit"
                    disabled={busy || !email.includes('@') || (hasPhone ? emailCode.length !== 6 : emailPassword.length < 1)}
                    onClick={() =>
                        router.post(
                            '/settings/email',
                            { email, code: emailCode, password: emailPassword },
                            { ...opts, onSuccess: () => setEmail('') },
                        )
                    }
                >
                    {__('Send the confirmation link')}
                </Button>
            </div>

            <HeadingSmall title={__('Mobile number')} description={__('Used for sign-in codes and to confirm important changes.')} />
            <p className="text-sm">
                {__('Current:')} <span className="font-medium">{phone ?? __('none')}</span>
            </p>
            {!codeSent ? (
                <div className="grid gap-3">
                    <Label htmlFor="new-phone">{__('New mobile number')}</Label>
                    <Input
                        id="new-phone"
                        type="tel"
                        autoComplete="tel"
                        placeholder="+1 555 123 4567"
                        value={newPhone}
                        onChange={(e) => setNewPhone(e.target.value)}
                    />
                    <InputError message={errors.phone} />
                    <Label htmlFor="phone-password">{__('Your password')}</Label>
                    <Input
                        id="phone-password"
                        type="password"
                        autoComplete="current-password"
                        value={phonePassword}
                        onChange={(e) => setPhonePassword(e.target.value)}
                    />
                    <InputError message={errors.password} />
                    <Button
                        className="w-fit"
                        disabled={busy || newPhone.trim().length < 8 || phonePassword.length < 1}
                        onClick={() => router.post('/settings/phone', { phone: newPhone, password: phonePassword }, opts)}
                    >
                        {__('Text a code to the new number')}
                    </Button>
                </div>
            ) : (
                <div className="grid gap-3">
                    <Label htmlFor="phone-code">{__('Code sent to your new number')}</Label>
                    <Input
                        id="phone-code"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={6}
                        value={phoneCode}
                        onChange={(e) => setPhoneCode(e.target.value.replace(/\D/g, ''))}
                        className="w-40"
                    />
                    <InputError message={errors.phone_code} />
                    <Button
                        className="w-fit"
                        disabled={busy || phoneCode.length !== 6}
                        onClick={() => router.post('/settings/phone/verify', { code: phoneCode }, opts)}
                    >
                        {__('Change my number')}
                    </Button>
                </div>
            )}
        </div>
    );
}
