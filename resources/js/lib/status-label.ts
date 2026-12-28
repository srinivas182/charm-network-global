import { __ } from '@/lib/i18n';

/** Stored values that read differently in US English, or need more than a capital letter. */
const SPECIAL: Record<string, string> = {
    cancelled: 'Canceled',
    canceled: 'Canceled',
    charged_back: 'Charged back',
    payout_return: 'Payout returned',
    in_review: 'In review',
    needs_changes: 'Needs changes',
    not_set_up: 'Not set up',
};

/**
 * A stored status ("cancelled", "charged_back", "paid") as readers see it, in US English
 * ("Canceled", "Charged back", "Paid"). 28 Dec: raw values showed British spellings on several screens.
 */
export function statusLabel(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }
    const special = SPECIAL[value];
    if (special) {
        return __(special);
    }
    const words = value.replace(/[_-]+/g, ' ').trim();

    return __(words.charAt(0).toUpperCase() + words.slice(1));
}
