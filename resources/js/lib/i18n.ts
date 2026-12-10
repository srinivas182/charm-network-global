import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

export type TranslateParams = Record<string, string | number>;

/** Replaces :name placeholders (Laravel style), longest names first. */
export function interpolate(text: string, params?: TranslateParams): string {
    if (!params) {
        return text;
    }

    return Object.keys(params)
        .sort((a, b) => b.length - a.length)
        .reduce((out, key) => out.replaceAll(`:${key}`, String(params[key])), text);
}

/** Translate with a dictionary keyed by the English text; English is returned when there is no entry. */
export function translate(dictionary: Record<string, string> | undefined, text: string, params?: TranslateParams): string {
    return interpolate(dictionary?.[text] ?? text, params);
}

/** `const t = useT(); t('Day :day of :days', { day, days })`. Uses the same lang/<locale>.json as the server. */
export function useT(): (text: string, params?: TranslateParams) => string {
    const { translations } = usePage<SharedData>().props;

    return useCallback((text: string, params?: TranslateParams) => translate(translations, text, params), [translations]);
}

/** BCP 47 tag for dates and numbers. */
export function useLocaleTag(): string {
    const { locale } = usePage<SharedData>().props;

    return locale === 'es' ? 'es-US' : 'en-US';
}

let dictionary: Record<string, string> = {};

/** Called on every page render (app.tsx) with the strings for the current language. */
export function setDictionary(next: Record<string, string> | undefined): void {
    dictionary = next ?? {};
}

/** Translate outside hooks (JSX text, constants rendered per page). Same keys as `useT`. */
export function __(text: string, params?: TranslateParams): string {
    return translate(dictionary, text, params);
}
