import { describe, expect, it } from 'vitest';
import { adminNav, backOfficeFor, isActive, memberNav } from '../lib/navigation';

describe('navigation', () => {
    it('has unique URLs and screen codes in each back office', () => {
        for (const nav of [memberNav, adminNav]) {
            expect(new Set(nav.map((i) => i.url)).size).toBe(nav.length);
            expect(new Set(nav.map((i) => i.code)).size).toBe(nav.length);
        }
    });

    it('uses D codes for members and A codes for admins', () => {
        expect(memberNav.every((i) => /^D\d+$/.test(i.code ?? ''))).toBe(true);
        expect(adminNav.every((i) => /^A\d+$/.test(i.code ?? ''))).toBe(true);
        expect(adminNav.every((i) => i.url.startsWith('/admin'))).toBe(true);
    });

    it('knows which back office a URL belongs to', () => {
        expect(backOfficeFor('/admin')).toBe('admin');
        expect(backOfficeFor('/admin/ledger?page=2')).toBe('admin');
        expect(backOfficeFor('/dashboard')).toBe('member');
        expect(backOfficeFor('/administrator-guide')).toBe('member');
    });

    it('marks the current item active, ignoring the query string', () => {
        expect(isActive('/wallet', '/wallet?tab=hold')).toBe(true);
        expect(isActive('/wallet', '/wallet-history')).toBe(false);
        // sub-pages keep their section lit; the closest item wins
        expect(isActive('/academy', '/academy/first-7-days/lessons/3')).toBe(true);
        expect(isActive('/team', '/team/health', ['/team', '/team/health'])).toBe(false);
        expect(isActive('/team/health', '/team/health', ['/team', '/team/health'])).toBe(true);
        expect(isActive('/admin', '/admin/members', ['/admin', '/admin/members'])).toBe(false);
    });
});

describe('adminNavFor', () => {
    it('shows only the screens a role may open', async () => {
        const { adminNavFor } = await import('../lib/navigation');
        const support = adminNavFor(['dashboard.view', 'members.view']).map((i) => i.url);

        expect(support).toEqual(['/admin', '/admin/members', '/admin/genealogy']);
        expect(adminNavFor([])).toEqual([]);
    });
});
