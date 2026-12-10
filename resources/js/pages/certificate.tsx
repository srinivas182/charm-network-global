import AppLogoIcon from '@/components/app-logo-icon';
import { __ } from '@/lib/i18n';
import { formatDate } from '@/types/commerce';
import { Head } from '@inertiajs/react';
import { BadgeCheck, CircleX } from 'lucide-react';

/** Public certificate check. */
export default function Certificate({ certificate }: { certificate: { name: string; course: string; date: string; code: string } | null }) {
    return (
        <>
            <Head title={__('Certificate check')} />
            <div className="flex min-h-screen items-center justify-center bg-[#F4F5F7] p-4 text-[#15171C]">
                <div className="w-full max-w-md rounded-2xl border bg-white p-8 text-center shadow-sm">
                    <AppLogoIcon className="mx-auto size-10 fill-current text-[#0E6B5C]" />
                    <p className="mt-2 text-sm font-semibold tracking-widest text-[#0E6B5C] uppercase">Charm Network Global Academy</p>
                    {certificate ? (
                        <>
                            <BadgeCheck className="mx-auto mt-6 size-12 text-emerald-600" aria-hidden />
                            <h1 className="mt-2 text-xl font-semibold">{__('This certificate is genuine')}</h1>
                            <p className="mt-4">
                                <strong>{certificate.name}</strong> {__('completed')} <strong>{certificate.course}</strong>{' '}
                                {__('on :date.', { date: formatDate(certificate.date) })}
                            </p>
                            <p className="mt-2 text-sm text-slate-500">{certificate.code}</p>
                        </>
                    ) : (
                        <>
                            <CircleX className="mx-auto mt-6 size-12 text-red-600" aria-hidden />
                            <h1 className="mt-2 text-xl font-semibold">{__('No certificate has this code')}</h1>
                            <p className="mt-2 text-sm text-slate-500">{__('Check the code on the certificate and try again.')}</p>
                        </>
                    )}
                </div>
            </div>
        </>
    );
}
