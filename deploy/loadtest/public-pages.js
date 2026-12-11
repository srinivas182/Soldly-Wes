/* global __ENV */
// SoldSolo load test (Sprint 22.2). Visitors browse the public sites the way real ones do:
// the agency site, the storefront home, the homes list, a property page and the estimate page.
//
// Run from GitHub: Actions > Load test > Run workflow (choose the site and the number of visitors).
// Or locally: k6 run -e BASE=https://soldsolo.com.au -e HOMES=https://homes.soldsolo.com.au deploy/loadtest/public-pages.js
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE = __ENV.BASE || 'https://soldsolo.com.au';
const HOMES = __ENV.HOMES || 'https://homes.soldsolo.com.au';
const PEAK = Number(__ENV.VUS || 30);

export const options = {
    scenarios: {
        browsing: {
            executor: 'ramping-vus',
            stages: [
                { duration: '30s', target: Math.ceil(PEAK / 3) },
                { duration: '2m', target: PEAK },
                { duration: '30s', target: 0 },
            ],
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'], // under 1% errors
        http_req_duration: ['p(95)<800'], // 95% of pages in under 0.8 seconds
        'http_req_duration{page:property}': ['p(95)<1000'],
    },
};

function get(url, page) {
    const res = http.get(url, { tags: { page }, headers: { 'User-Agent': 'SoldSolo-loadtest/1.0' } });
    check(res, { [`${page} is 200`]: (r) => r.status === 200 });
    return res;
}

export default function () {
    get(`${BASE}/`, 'agency-home');
    sleep(1 + Math.random() * 2);
    get(`${HOMES}/`, 'storefront-home');
    sleep(1 + Math.random() * 2);
    const list = get(`${HOMES}/properties`, 'properties');
    // Open one of the properties on the list, as a visitor would.
    const links = (list.body || '').match(/\/property\/[a-z0-9-]+/g) || [];
    if (links.length > 0) {
        sleep(1 + Math.random() * 2);
        get(`${HOMES}${links[Math.floor(Math.random() * links.length)]}`, 'property');
    }
    sleep(1 + Math.random() * 2);
    get(`${HOMES}/estimate`, 'estimate');
    sleep(2 + Math.random() * 3);
}
