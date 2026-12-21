import { releaseCountdown } from '@/lib/release';
import { describe, expect, it } from 'vitest';

describe('releaseCountdown', () => {
    const earned = '2026-12-16T15:00:00Z';
    const release = '2026-12-29T15:00:00Z'; // 13 days

    it('counts whole days left, rounding up', () => {
        const c = releaseCountdown(earned, release, new Date('2026-12-21T09:00:00Z'));
        expect(c.held).toBe(true);
        expect(c.daysLeft).toBe(9);
        expect(c.progress).toBeGreaterThan(0.3);
        expect(c.progress).toBeLessThan(0.45);
    });

    it('never shows zero days while still held', () => {
        expect(releaseCountdown(earned, release, new Date('2026-12-29T14:00:00Z')).daysLeft).toBe(1);
    });

    it('is released at the release time', () => {
        expect(releaseCountdown(earned, release, new Date('2026-12-29T15:00:00Z'))).toEqual({ held: false, daysLeft: 0, progress: 1 });
    });
});
