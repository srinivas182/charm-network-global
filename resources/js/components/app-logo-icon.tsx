import { __ } from '@/lib/i18n';
import { SVGAttributes } from 'react';

/** Charm Network Global mark (placeholder until CNG supplies its logo). */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" role="img" aria-label={__('Charm Network Global')}>
            <path d="M20 4a16 16 0 1 0 11.3 27.3l-3.5-3.5A11 11 0 1 1 27.8 12.2l3.5-3.5A15.9 15.9 0 0 0 20 4Z" />
            <circle cx="30" cy="20" r="3.5" />
        </svg>
    );
}
