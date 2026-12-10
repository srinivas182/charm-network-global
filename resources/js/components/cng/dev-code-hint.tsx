import { __ } from '@/lib/i18n';
/** Local development only: shows the code that would have been texted. Never rendered in production. */
export default function DevCodeHint({ code }: { code: string | null | undefined }) {
    if (!code) {
        return null;
    }

    return (
        <p className="rounded-md border border-dashed border-amber-400 bg-amber-50 px-3 py-2 text-center text-xs text-amber-900">
            {__('Local test mode — your code is')} <strong className="font-mono">{code}</strong>
        </p>
    );
}
