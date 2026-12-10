import { describe, expect, it } from 'vitest';
import { urlBase64ToUint8Array } from '../lib/pwa';

describe('phone notifications', () => {
    it('decodes the URL-safe VAPID public key into the 65-byte key the browser expects', () => {
        const key = urlBase64ToUint8Array('BADvfhs1dd5bSyMwpwJh11x9V3bsoWmUsvWXF_c5CKovoJ2THgJ95bGbfzuHtSB3zNQQO_EHxIQNWulU6Xk2Su0');

        expect(key.length).toBe(65);
        expect(key[0]).toBe(4); // uncompressed P-256 point
    });
});
