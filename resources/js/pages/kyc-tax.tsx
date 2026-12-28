import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, useForm, usePage } from '@inertiajs/react';
import { FileText, IdCard, Lock } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type Status = 'submitted' | 'approved' | 'rejected';

interface Props {
    taxForm: { form: 'w9' | 'w8ben'; status: Status; legalName: string; tin: string | null; signedAt: string; note: string | null } | null;
    kyc: { status: Status; document: string; at: string | null; note: string | null } | null;
    name: string;
}

const statusBadge: Record<Status, { label: string; cls: string }> = {
    submitted: { label: 'Waiting for review', cls: 'border-sky-300 text-sky-800' },
    approved: { label: 'Approved', cls: 'border-emerald-300 text-emerald-700' },
    rejected: { label: 'Needs a fix', cls: 'border-red-300 text-red-700' },
};

const classifications = [
    ['individual', 'Individual'],
    ['sole_proprietor', 'Sole proprietor'],
    ['llc', 'LLC'],
    ['c_corp', 'C corporation'],
    ['s_corp', 'S corporation'],
    ['partnership', 'Partnership'],
    ['trust', 'Trust / estate'],
] as const;

/** D11 · KYC and tax forms. */
export default function KycTax({ taxForm, kyc, name }: Props) {
    const { flash } = usePage<SharedData>().props;

    return (
        <AppLayout breadcrumbs={[{ title: __('KYC & tax'), href: '/kyc-tax' }]}>
            <Head title={__('KYC & tax')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{__('KYC & tax forms')}</h1>
                    <p className="text-muted-foreground text-sm">
                        {__('We need these before we can pay your commissions. They are stored encrypted and seen only by our compliance team.')}
                    </p>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                <div className="grid gap-4 xl:grid-cols-2">
                    <TaxFormCard current={taxForm} name={name} />
                    <KycCard current={kyc} />
                </div>
            </div>
        </AppLayout>
    );
}

function Current({ status, children, note }: { status: Status; children: React.ReactNode; note: string | null }) {
    return (
        <div className="bg-muted/40 grid gap-1 rounded-md p-3 text-sm">
            <p className="flex items-center gap-2">
                {children}{' '}
                <Badge variant="outline" className={statusBadge[status].cls}>
                    {__(statusBadge[status].label)}
                </Badge>
            </p>
            {note && (
                <p className="text-red-700">
                    {__('Note from compliance:')} {note}
                </p>
            )}
        </div>
    );
}

function TaxFormCard({ current, name }: { current: Props['taxForm']; name: string }) {
    const [open, setOpen] = useState(current === null || current.status === 'rejected');
    const form = useForm({
        form: 'w9' as 'w9' | 'w8ben',
        legal_name: name,
        business_name: '',
        tax_classification: 'individual',
        tin_type: 'ssn',
        tin: '',
        country: 'US',
        address: { line1: '', city: '', region: '', postal_code: '' },
        date_of_birth: '',
        signed_name: '',
        certify: false,
    });
    const { data, setData, errors } = form;
    const w9 = data.form === 'w9';
    const e = errors as Record<string, string>;

    const choose = (f: 'w9' | 'w8ben') =>
        form.setData((d) => ({
            ...d,
            form: f,
            tin_type: f === 'w9' ? 'ssn' : 'foreign',
            country: f === 'w9' ? 'US' : d.country === 'US' ? '' : d.country,
            tin: '',
        }));

    const submit = (ev: FormEvent) => {
        ev.preventDefault();
        form.post('/kyc-tax/tax-form', { preserveScroll: true, onSuccess: () => setOpen(false) });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <FileText className="size-4" /> {__('Tax form')}
                </CardTitle>
                <CardDescription>
                    {__('US persons complete a W-9; everyone else a W-8BEN. Used for your year-end 1099-NEC where one applies.')}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                {current && (
                    <Current status={current.status} note={current.note}>
                        {current.form === 'w9' ? 'W-9' : 'W-8BEN'} · {current.legalName} {current.tin && `· ${current.tin}`} {__('· signed')}{' '}
                        {formatDateTime(current.signedAt)}
                    </Current>
                )}
                {/* Waiting for review: nothing to send (test observation). Approved: only if details changed (the IRS asks for a new form then). */}
                {!open && current?.status === 'submitted' ? (
                    <p className="text-muted-foreground text-sm">
                        {__('Your form is waiting for review. You can send a new one only if it is rejected.')}
                    </p>
                ) : !open && current?.status === 'approved' ? (
                    <button
                        type="button"
                        className="text-muted-foreground justify-self-start text-sm underline underline-offset-4"
                        onClick={() => setOpen(true)}
                    >
                        {__('My details changed: send an updated form')}
                    </button>
                ) : !open ? (
                    <Button variant="outline" className="justify-self-start" onClick={() => setOpen(true)}>
                        {__('Submit a new form')}
                    </Button>
                ) : (
                    <form onSubmit={submit} className="grid gap-3">
                        <div className="grid grid-cols-2 gap-2">
                            {(['w9', 'w8ben'] as const).map((f) => (
                                <button
                                    type="button"
                                    key={f}
                                    onClick={() => choose(f)}
                                    className={cn(
                                        'rounded-lg border p-3 text-left text-sm',
                                        data.form === f && 'border-[#990000] ring-2 ring-[#990000]/30',
                                    )}
                                >
                                    <span className="font-medium">{f === 'w9' ? 'W-9' : 'W-8BEN'}</span>
                                    <span className="text-muted-foreground block text-xs">
                                        {f === 'w9' ? __('I am a US citizen or US resident') : __('I am not a US person')}
                                    </span>
                                </button>
                            ))}
                        </div>
                        <Field label={__('Legal name (as on your tax return)')} error={e.legal_name}>
                            <Input value={data.legal_name} onChange={(ev) => setData('legal_name', ev.target.value)} />
                        </Field>
                        {w9 && (
                            <>
                                <Field label={__('Business name (if different, optional)')} error={e.business_name}>
                                    <Input value={data.business_name} onChange={(ev) => setData('business_name', ev.target.value)} />
                                </Field>
                                <Field label={__('Federal tax classification')} error={e.tax_classification}>
                                    <select
                                        className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                                        value={data.tax_classification}
                                        onChange={(ev) => setData('tax_classification', ev.target.value)}
                                    >
                                        {classifications.map(([v, l]) => (
                                            <option key={v} value={v}>
                                                {__(l)}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                            </>
                        )}
                        <div className="grid gap-3 sm:grid-cols-[10rem_1fr]">
                            <Field label={__('Number type')} error={e.tin_type}>
                                <select
                                    className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                                    value={data.tin_type}
                                    onChange={(ev) => setData('tin_type', ev.target.value)}
                                >
                                    {w9 ? (
                                        <>
                                            <option value="ssn">{__('SSN')}</option>
                                            <option value="ein">{__('EIN')}</option>
                                        </>
                                    ) : (
                                        <>
                                            <option value="foreign">{__('Foreign tax ID')}</option>
                                            <option value="none">{__("I don't have one")}</option>
                                        </>
                                    )}
                                </select>
                            </Field>
                            {data.tin_type !== 'none' && (
                                <Field
                                    label={
                                        w9
                                            ? data.tin_type === 'ssn'
                                                ? __('Social Security number')
                                                : __('Employer ID number')
                                            : __('Tax ID in your country')
                                    }
                                    error={e.tin}
                                >
                                    <Input
                                        autoComplete="off"
                                        value={data.tin}
                                        placeholder={w9 ? (data.tin_type === 'ssn' ? '123-45-6789' : '12-3456789') : ''}
                                        onChange={(ev) => setData('tin', ev.target.value)}
                                    />
                                </Field>
                            )}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label={__('Street address')} error={e['address.line1']}>
                                <Input
                                    value={data.address.line1}
                                    onChange={(ev) => setData('address', { ...data.address, line1: ev.target.value })}
                                />
                            </Field>
                            <Field label={__('City')} error={e['address.city']}>
                                <Input value={data.address.city} onChange={(ev) => setData('address', { ...data.address, city: ev.target.value })} />
                            </Field>
                            <Field label={w9 ? __('State') : __('Region (optional)')} error={e['address.region']}>
                                <Input
                                    value={data.address.region}
                                    onChange={(ev) => setData('address', { ...data.address, region: ev.target.value })}
                                />
                            </Field>
                            <Field label={__('Postal code')} error={e['address.postal_code']}>
                                <Input
                                    value={data.address.postal_code}
                                    onChange={(ev) => setData('address', { ...data.address, postal_code: ev.target.value })}
                                />
                            </Field>
                            {!w9 && (
                                <>
                                    <Field label={__('Country (2 letters, e.g. CA)')} error={e.country}>
                                        <Input
                                            maxLength={2}
                                            value={data.country}
                                            onChange={(ev) => setData('country', ev.target.value.toUpperCase())}
                                        />
                                    </Field>
                                    <Field label={__('Date of birth')} error={e.date_of_birth}>
                                        <Input type="date" value={data.date_of_birth} onChange={(ev) => setData('date_of_birth', ev.target.value)} />
                                    </Field>
                                </>
                            )}
                        </div>
                        <label className="flex items-start gap-2 text-sm">
                            <input type="checkbox" className="mt-1" checked={data.certify} onChange={(ev) => setData('certify', ev.target.checked)} />
                            <span>
                                {w9
                                    ? __(
                                          'Under penalties of perjury, I certify that the number shown is my correct taxpayer identification number, that I am not subject to backup withholding, and that I am a U.S. citizen or other U.S. person.',
                                      )
                                    : __(
                                          'Under penalties of perjury, I certify that I am the beneficial owner of this income, that I am not a U.S. person, and that the information on this form is true, correct, and complete.',
                                      )}
                            </span>
                        </label>
                        <InputError message={e.certify} />
                        <Field label={__('Type your full name to sign')} error={e.signed_name}>
                            <Input value={data.signed_name} onChange={(ev) => setData('signed_name', ev.target.value)} />
                        </Field>
                        <div className="flex items-center gap-3">
                            <Button type="submit" disabled={form.processing} className="bg-[#990000] hover:bg-[#7a0000]">
                                {__('Sign and submit')}
                            </Button>
                            <span className="text-muted-foreground flex items-center gap-1 text-xs">
                                <Lock className="size-3.5" /> {__('Your tax number is encrypted; only the last four digits are shown again.')}
                            </span>
                        </div>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

function KycCard({ current }: { current: Props['kyc'] }) {
    const [open, setOpen] = useState(current === null || current.status === 'rejected');
    const form = useForm<{ document_type: string; front: File | null; back: File | null }>({
        document_type: 'drivers_license',
        front: null,
        back: null,
    });
    const e = form.errors as Record<string, string>;

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <IdCard className="size-4" /> {__('ID check')}
                </CardTitle>
                <CardDescription>{__('A clear photo of a government ID in your name. JPG, PNG, WebP, or PDF, up to 10 MB.')}</CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                {current && (
                    <Current status={current.status} note={current.note}>
                        {current.document.replace('_', ' ')} {__('· sent')} {formatDateTime(current.at)}
                    </Current>
                )}
                {!open && (current?.status === 'submitted' || current?.status === 'approved') ? (
                    <p className="text-muted-foreground text-sm">
                        {current.status === 'approved'
                            ? __('Your ID is approved. Nothing else is needed.')
                            : __('Your ID is waiting for review. You can upload a new one only if it is rejected.')}
                    </p>
                ) : !open ? (
                    <Button variant="outline" className="justify-self-start" onClick={() => setOpen(true)}>
                        {__('Upload a new ID')}
                    </Button>
                ) : (
                    <form
                        className="grid gap-3"
                        onSubmit={(ev) => {
                            ev.preventDefault();
                            form.post('/kyc-tax/kyc', { forceFormData: true, preserveScroll: true, onSuccess: () => setOpen(false) });
                        }}
                    >
                        <Field label={__('Document')} error={e.document_type}>
                            <select
                                className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                                value={form.data.document_type}
                                onChange={(ev) => form.setData('document_type', ev.target.value)}
                            >
                                <option value="drivers_license">{__("Driver's license")}</option>
                                <option value="passport">{__('Passport')}</option>
                                <option value="id_card">{__('National ID card')}</option>
                            </select>
                        </Field>
                        <Field label={__('Front')} error={e.front}>
                            <Input
                                type="file"
                                accept="image/jpeg,image/png,image/webp,application/pdf"
                                onChange={(ev) => form.setData('front', ev.target.files?.[0] ?? null)}
                            />
                        </Field>
                        {form.data.document_type !== 'passport' && (
                            <Field label={__('Back')} error={e.back}>
                                <Input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                    onChange={(ev) => form.setData('back', ev.target.files?.[0] ?? null)}
                                />
                            </Field>
                        )}
                        <Button
                            type="submit"
                            disabled={form.processing || !form.data.front}
                            className="justify-self-start bg-[#990000] hover:bg-[#7a0000]"
                        >
                            {__('Upload securely')}
                        </Button>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

function Field({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
    return (
        <div className="grid gap-1.5">
            {/* The label wraps the control, so every input and select is named for screen readers. */}
            <label className="grid gap-1.5">
                <span className="text-sm leading-none font-medium">{label}</span>
                {children}
            </label>
            <InputError message={error} />
        </div>
    );
}
