import { initials } from '@/components/cng/team-org-chart';
import { describe, expect, it } from 'vitest';

describe('team tree cards (Sprint 25f)', () => {
    it('uses the first letters of the first and last name', () => {
        expect(initials('William Isaac Mills')).toBe('WM');
        expect(initials('  ana  ')).toBe('A');
        expect(initials('')).toBe('?');
    });
});
