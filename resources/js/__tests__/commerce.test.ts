import { describe, expect, it } from 'vitest';

import { emptyAddress, formatDate } from '@/types/commerce';

describe('commerce helpers', () => {
    it('formats business dates without shifting the day across time zones', () => {
        expect(formatDate('2027-01-08')).toBe('Jan 8, 2027');
        expect(formatDate('2027-01-08T05:00:00.000000Z')).toBe('Jan 8, 2027');
        expect(formatDate(null)).toBe('—');
    });

    it('starts new addresses in the United States', () => {
        expect(emptyAddress('Ana').country).toBe('US');
        expect(emptyAddress('Ana').name).toBe('Ana');
    });
});
