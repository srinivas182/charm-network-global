import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type ImgHTMLAttributes } from 'react';

/** The Charm Network Global seal (round badge). Works on light and dark backgrounds. */
export default function AppLogoIcon({ className, ...props }: ImgHTMLAttributes<HTMLImageElement>) {
    return (
        <img
            src="/brand/seal-192.png"
            alt={__('Charm Network Global')}
            className={cn('aspect-square rounded-full object-contain', className)}
            {...props}
        />
    );
}

/** The "Charm Network Global" wordmark. Use tone "light" on dark backgrounds. */
export function BrandWordmark({ tone = 'dark', className }: { tone?: 'dark' | 'light'; className?: string }) {
    return (
        <img
            src={tone === 'light' ? '/brand/wordmark-light.png' : '/brand/wordmark-dark.png'}
            alt={__('Charm Network Global')}
            className={cn('h-10 w-auto object-contain', className)}
        />
    );
}
