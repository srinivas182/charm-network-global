import { describe, expect, it } from 'vitest';
import { formatCents } from '../lib/money';

describe('formatCents', () => {
    it('formats integer cents as dollars', () => {
        expect(formatCents(13333)).toBe('$133.33');
        expect(formatCents(19999)).toBe('$199.99');
        expect(formatCents(133333)).toBe('$1,333.33');
        expect(formatCents(0)).toBe('$0.00');
        expect(formatCents(5)).toBe('$0.05');
    });

    it('formats negative amounts (clawbacks)', () => {
        expect(formatCents(-3000)).toBe('−$30.00');
    });

    it('rejects non-integer amounts', () => {
        expect(() => formatCents(19.99)).toThrow();
    });
});
