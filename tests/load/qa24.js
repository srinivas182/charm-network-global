// QA-24 load test (k6). Run against STAGING, never production. See docs/runbooks/load-test.md.
//
//   php artisan cng:seed-network --members=100000      # on staging, once
//   php artisan cng:load-sessions --count=500           # signed-in member sessions
//   BASE_URL=https://staging.example.com SHOPIFY_SECRET=... k6 run tests/load/qa24.js
//
// Scenarios run together:
//   visitors  - public landing and join pages
//   members   - signed-in members moving around the back office
//   shopify   - signed Shopify order webhooks (each posts commissions on the queue)
import http from 'k6/http';
import crypto from 'k6/crypto';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const SECRET = __ENV.SHOPIFY_SECRET || '';
const PEAK = Number(__ENV.PEAK_MEMBERS || 1000);
const sessions = new SharedArray('sessions', () => open(__ENV.SESSIONS_FILE || '../../storage/app/load-sessions.txt').split('\n').filter((l) => l.includes('=')));

export const options = {
    scenarios: {
        visitors: { executor: 'ramping-vus', exec: 'visitor', stages: [{ duration: '2m', target: Math.round(PEAK / 4) }, { duration: '10m', target: Math.round(PEAK / 4) }, { duration: '1m', target: 0 }] },
        members: { executor: 'ramping-vus', exec: 'member', stages: [{ duration: '2m', target: PEAK }, { duration: '10m', target: PEAK }, { duration: '1m', target: 0 }] },
        shopify: { executor: 'constant-arrival-rate', exec: 'shopify', rate: Number(__ENV.ORDERS_PER_SECOND || 20), timeUnit: '1s', duration: '12m', preAllocatedVUs: 50 },
    },
    // Pass criteria (Sprint 24d): docs/runbooks/load-test.md section 3. The run stops early if failures pass 1%.
    thresholds: {
        http_req_failed: [{ threshold: 'rate<0.01', abortOnFail: true, delayAbortEval: '1m' }],
        'http_req_failed{scenario:shopify}': ['rate<0.001'], // webhooks must not be lost: Shopify retries, but we should not rely on it
        checks: ['rate>0.99'],
        'http_req_duration{kind:page}': ['p(95)<800', 'p(99)<2000'],
        'http_req_duration{kind:page,scenario:members}': ['p(95)<800'],
        'http_req_duration{kind:webhook}': ['p(95)<300', 'p(99)<1000'],
    },
};

const memberPages = ['/dashboard', '/wallet', '/commissions', '/books', '/team', '/support'];

export function visitor() {
    for (const path of ['/', '/join', '/health']) {
        const r = http.get(`${BASE}${path}`, { tags: { kind: 'page' } });
        check(r, { 'public page ok': (res) => res.status === 200 });
        sleep(1 + Math.random() * 2);
    }
}

export function member() {
    const cookie = sessions[__VU % sessions.length];
    const headers = { Cookie: cookie, 'X-Inertia': 'true', 'X-Inertia-Version': __ENV.INERTIA_VERSION || '' };
    for (const path of memberPages) {
        const r = http.get(`${BASE}${path}`, { headers, tags: { kind: 'page' }, redirects: 0 });
        check(r, { 'member page ok': (res) => res.status === 200 || res.status === 409 });
        sleep(2 + Math.random() * 4);
    }
}

let seq = 0;
export function shopify() {
    seq += 1;
    const id = 900000000 + __VU * 100000 + seq;
    const body = JSON.stringify({
        id, name: `#LT${id}`, email: `loadtest+${id}@example.com`, created_at: new Date().toISOString(),
        cancelled_at: null, financial_status: 'paid', current_subtotal_price: '120.00',
        note_attributes: [{ name: 'cng_ref', value: String(3334 + (id % 90000)) }],
    });
    const hmac = crypto.hmac('sha256', SECRET, body, 'base64');
    const r = http.post(`${BASE}/webhooks/shopify`, body, {
        headers: { 'Content-Type': 'application/json', 'X-Shopify-Hmac-Sha256': hmac, 'X-Shopify-Event-Id': `lt-${id}`, 'X-Shopify-Topic': 'orders/paid' },
        tags: { kind: 'webhook' },
    });
    check(r, { 'webhook accepted': (res) => res.status === 200 });
}
