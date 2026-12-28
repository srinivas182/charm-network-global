import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';

import CommissionLineRow from '@/components/cng/commission-line';
import type { CommissionLine } from '@/types/commerce';

const base: CommissionLine = {
    id: 1,
    memberId: 3338,
    memberName: 'Ella Brooks',
    kind: 'books',
    source: null,
    sourceRef: 'PAYOUT-1',
    buyer: null,
    level: null,
    depth: null,
    bucket: null,
    rule: 'Paid out to your Paymenture account',
    ruleCode: 'payout',
    grossCents: -13333,
    netCents: -13333,
    planVersion: 'v30',
    earnedAt: '2026-11-06T21:30:00Z',
    releaseAt: '2026-11-06T21:30:00Z',
    held: false,
    reverses: null,
};

describe('commission line', () => {
    // 28 Dec: a payout line made Commissions and Wallet crash for members who had been paid.
    it.each(['payout', 'payout_return', 'chargeback_fee'] as const)('shows a %s line without crashing', (kind) => {
        const html = renderToStaticMarkup(
            <ul>
                <CommissionLineRow line={{ ...base, kind }} />
            </ul>,
        );
        expect(html).toContain('<button');
    });

    it('falls back safely for a kind it does not know yet', () => {
        const html = renderToStaticMarkup(
            <ul>
                <CommissionLineRow line={{ ...base, kind: 'something_new' as CommissionLine['kind'] }} />
            </ul>,
        );
        expect(html).toContain('Wallet entry');
    });
});
