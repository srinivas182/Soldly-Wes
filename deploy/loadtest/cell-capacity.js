/* global __ENV */
// Sprint 49.6: how many agencies one cell can carry. Run against a load-test cell filled by
//   php artisan soldly:loadtest:seed --agencies=5000
// Visitors browse the public search while agents and principals of random agencies sign in and use
// their back office at the same time: their day, listings, pipeline and inbox.
//
// Target (Sprint 49 spec): 95% of pages under 0.5 s on the server, under 1% errors.
//   k6 run -e BASE=https://cell-load.soldsolo.com.au -e AGENCIES=5000 -e VUS=200 deploy/loadtest/cell-capacity.js
// The share of agents who are online at the busiest moment decides VUS: 5,000 agencies x 4 agents x
// 5% online at once = 1,000 people, each making a request every few seconds, is about 200 visitors here.
import { check, group, sleep } from 'k6';
import http from 'k6/http';
import { Trend } from 'k6/metrics';

const appTime = new Trend('app_time', true);

const BASE = __ENV.BASE || 'https://soldsolo.com.au';
const AGENCIES = Number(__ENV.AGENCIES || 5000);
const PEAK = Number(__ENV.VUS || 100);
const HOLD = __ENV.HOLD || '5m';

export const options = {
    scenarios: {
        visitors: {
            executor: 'ramping-vus',
            exec: 'visitor',
            stages: [
                { duration: '1m', target: Math.ceil(PEAK * 0.4) },
                { duration: HOLD, target: Math.ceil(PEAK * 0.4) },
                { duration: '30s', target: 0 },
            ],
        },
        agents: {
            executor: 'ramping-vus',
            exec: 'agent',
            stages: [
                { duration: '1m', target: Math.ceil(PEAK * 0.6) },
                { duration: HOLD, target: Math.ceil(PEAK * 0.6) },
                { duration: '30s', target: 0 },
            ],
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'], // under 1% errors
        app_time: ['p(95)<500'], // 95% of pages built in under 0.5 s
        'app_time{area:back-office}': ['p(95)<500'],
        'app_time{area:public}': ['p(95)<500'],
    },
};

const HEADERS = { 'User-Agent': 'SoldSolo-loadtest/1.0' };

function measure(res, name, area) {
    check(res, { [`${name} answered`]: (r) => r.status === 200 });
    const timing = /app;dur=([0-9.]+)/.exec(res.headers['Server-Timing'] || '');
    if (timing) appTime.add(Number(timing[1]), { page: name, area });
    return res;
}

function get(path, name, area) {
    return measure(http.get(`${BASE}${path}`, { headers: HEADERS, tags: { page: name, area } }), name, area);
}

function think() {
    sleep(2 + Math.random() * 4);
}

export function visitor() {
    group('public', () => {
        get('/', 'home', 'public');
        think();
        get('/buy', 'search', 'public');
        think();
        get(
            `/buy?suburb=${encodeURIComponent(['Seaview', 'Bayview', 'Hillcrest', 'Northbank', 'Riverside'][Math.floor(Math.random() * 5)])}`,
            'search-suburb',
            'public',
        );
        think();
    });
}

function signIn(email) {
    http.get(`${BASE}/login`, { headers: HEADERS, tags: { page: 'login-page', area: 'auth' } });
    const jar = http.cookieJar();
    const token = (jar.cookiesForURL(`${BASE}/login`)['XSRF-TOKEN'] || [''])[0];
    const res = http.post(`${BASE}/login`, JSON.stringify({ email, password: 'password', remember: false }), {
        headers: {
            ...HEADERS,
            'Content-Type': 'application/json',
            Accept: 'text/html',
            'X-XSRF-TOKEN': decodeURIComponent(token),
            'X-Requested-With': 'XMLHttpRequest',
        },
        redirects: 0,
        tags: { page: 'login', area: 'auth' },
    });
    return check(res, { 'signed in': (r) => r.status === 302 || r.status === 409 || r.status === 200 });
}

export function agent() {
    const agency = 1 + Math.floor(Math.random() * AGENCIES);
    const principal = Math.random() < 0.2;
    const email = principal ? `principal@a${agency}.load.test` : `agent${1 + Math.floor(Math.random() * 4)}@a${agency}.load.test`;
    if (!signIn(email)) {
        sleep(5);
        return;
    }
    group('back office', () => {
        const pages = principal
            ? [
                  ['/agency', 'agency-home'],
                  ['/agency/listings', 'agency-listings'],
                  ['/agency/pipeline', 'agency-pipeline'],
                  ['/agency/inbox', 'agency-inbox'],
              ]
            : [
                  ['/agent', 'agent-day'],
                  ['/agent/listings', 'agent-listings'],
                  ['/agent/pipeline', 'agent-pipeline'],
                  ['/agent/inbox', 'agent-inbox'],
              ];
        for (let round = 0; round < 3; round++) {
            for (const [path, name] of pages) {
                get(path, name, 'back-office');
                think();
            }
        }
    });
    http.cookieJar().clear(BASE);
}
