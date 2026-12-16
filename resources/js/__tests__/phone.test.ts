import { normalisePhone } from '@/lib/phone';
import { describe, expect, it } from 'vitest';

describe('normalisePhone', () => {
    it('matches the server rules', () => {
        expect(normalisePhone('(555) 123-4567')).toBe('+15551234567');
        expect(normalisePhone('+44 7700 900123')).toBe('+447700900123');
        expect(normalisePhone('12345')).toBeNull();
        expect(normalisePhone('555-abc-4567')).toBeNull();
        expect(normalisePhone('+0 123 456 789')).toBeNull();
    });
});
