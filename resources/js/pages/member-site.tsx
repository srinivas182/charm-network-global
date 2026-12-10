import SiteRenderer from '@/components/cng/site/site-renderer';
import { type SiteProps } from '@/components/cng/site/types';
import { Head } from '@inertiajs/react';

/** A member's website on their personal link (or the full-screen preview from the builder). */
export default function MemberSitePage(props: SiteProps) {
    return (
        <>
            <Head title={`${props.member.name} · Charm Network Global`} />
            {props.mode === 'preview' && (
                <div className="sticky top-0 z-20 bg-amber-400 px-4 py-2 text-center text-sm font-semibold text-amber-950">
                    Preview · {props.site.language === 'es' ? 'Así verán tu sitio los visitantes' : 'This is how visitors will see your website'}
                </div>
            )}
            <SiteRenderer {...props} />
        </>
    );
}
