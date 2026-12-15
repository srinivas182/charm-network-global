import { __ } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';

/** English / Español switch. Saved to the account when signed in (emails and alerts follow it). */
export default function LanguageSwitch({ className = '' }: { className?: string }) {
    const { locale, locales } = usePage<SharedData>().props;

    return (
        <div className={`flex items-center gap-1 ${className}`} role="group" aria-label={__('Language / Idioma')}>
            <Languages className="text-muted-foreground size-4" aria-hidden />
            {Object.entries(locales).map(([code, name]) => (
                <button
                    key={code}
                    type="button"
                    lang={code}
                    aria-pressed={locale === code}
                    onClick={() => locale !== code && router.post('/locale', { locale: code }, { preserveScroll: true })}
                    className={`min-h-9 rounded-md px-2 text-sm pointer-coarse:min-h-11 ${locale === code ? 'bg-[#990000] font-semibold text-white' : 'text-muted-foreground hover:bg-muted hover:text-foreground'}`}
                >
                    {name}
                </button>
            ))}
        </div>
    );
}
