import { centsToLocalMinor, formatLocal } from '@/lib/money';
import { describe, expect, it } from 'vitest';

describe('approximate local amounts (display only)', () => {
    it('converts with integer maths and rounds down, like the server', () => {
        expect(centsToLocalMinor(25332, 17_234_567, 2)).toBe(436_586);
        expect(centsToLocalMinor(10000, 151_000_000, 0)).toBe(15_100);
        expect(centsToLocalMinor(1, 999_999, 2)).toBe(0);
    });

    it('formats with the local symbol and decimals', () => {
        expect(formatLocal(436_586, 'MXN', 2)).toBe('MX$4,365.86');
        expect(formatLocal(15_100, 'JPY', 0)).toBe('¥15,100');
        expect(formatLocal(1_250, 'GBP', 2)).toBe('£12.50');
        expect(formatLocal(500, 'XYZ', 2)).toBe('XYZ 5.00');
    });
});
