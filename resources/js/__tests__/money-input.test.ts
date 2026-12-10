import { describe, expect, it } from 'vitest';
import { centsToInput, parseDollars } from '../lib/money';

describe('money inputs', () => {
    it('parses typed dollar amounts into integer cents without floats', () => {
        expect(parseDollars('150')).toBe(15000);
        expect(parseDollars('133.33')).toBe(13333);
        expect(parseDollars('$1,234.5')).toBe(123450);
        expect(parseDollars('0.07')).toBe(7);
        expect(parseDollars('12.345')).toBeNull();
        expect(parseDollars('-5')).toBeNull();
        expect(parseDollars('abc')).toBeNull();
        expect(centsToInput(13333)).toBe('133.33');
        expect(centsToInput(5)).toBe('0.05');
    });
});
