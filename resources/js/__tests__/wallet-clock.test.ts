import { daysUntil, timeLeft } from '@/components/cng/wallet-clock';
import { describe, expect, it } from 'vitest';

describe('wallet clock (Sprint 25e)', () => {
    it('counts down to the next release in days, hours and minutes', () => {
        const now = new Date('2026-12-23T10:00:00Z');

        expect(timeLeft('2026-12-25T13:30:00Z', now)).toEqual({ days: 2, hours: 3, minutes: 30 });
        expect(timeLeft('2026-12-23T10:00:30Z', now)).toEqual({ days: 0, hours: 0, minutes: 1 });
        expect(timeLeft('2026-12-23T09:00:00Z', now)).toBeNull();
    });

    it('counts whole days to the payout date', () => {
        const now = new Date(2026, 11, 23, 18, 0);

        expect(daysUntil('2026-12-31', now)).toBe(8);
        expect(daysUntil('2026-12-23', now)).toBe(0);
    });
});
