"""
End-to-end journeys for the launch check (Sprint 32.4).

Signs in as each demo role on a running Soldly (staging, or a local server with demo data) and
walks the main pages in a real browser, then checks the security headers and that public pages
fit a phone screen. For every page it checks: the page loads (status under
400), no errors in the browser console, one main heading, images have alt text, buttons and links
have names, form fields have labels, the page language is set, and how long it took. Writes a
Markdown report.

    pip install playwright && playwright install chromium
    BASE_URL=https://staging.soldly.com.au ADMIN_EMAIL=... ADMIN_PASSWORD=... TWO_FACTOR_CODE=... \\
        python tests/e2e/journeys.py report.md

Demo accounts (password "password"): kate@seller, sam@northbank (agent), jess@northbank (principal).
"""
import asyncio
import os
import sys
import time

from playwright.async_api import async_playwright

BASE = os.environ.get('BASE_URL', 'http://localhost:8000').rstrip('/')
CHROME = os.environ.get('CHROME_PATH')  # optional system Chrome

JOURNEYS = {
    'Visitor': (None, [
        '/', '/buy', '/rent', '/sold', '/sell', '/sell/privately', '/rent-out-privately', '/pricing', '/agents', '/websites', '/join',
        '/for-agents', '/about', '/help', '/privacy', '/terms', '/login', '/register',
    ]),
    'Private seller': ('kate@seller.soldly.test', ['/seller', '/packages', '/packages/buy?package=plus', '/packages/buy?package=landlord-essentials', '/seller/rentals/new']),
    'Agency principal': ('jess@northbank.soldly.test', [
        '/agency', '/agency/listings', '/agency/portals', '/agency/portal-health', '/agency/website-builder', '/agency/billing', '/agency/packages',
        '/agency/team', '/agency/crm', '/agency/inbox', '/agency/website/requests',
    ]),
    'Agent': ('sam@northbank.soldly.test', ['/agent', '/agent/listings', '/agent/socialrealestate', '/agent/inbox']),
    'Super admin': ('ADMIN', ['/admin', '/admin/pricing', '/admin/portal-links', '/admin/portal-health', '/admin/sre-statement', '/admin/listings', '/admin/website-requests']),
}

CHECKS = """() => {
  const byFor = el => el.id && document.querySelector(`label[for="${CSS.escape(el.id)}"]`);
  const named = el => (el.textContent || '').trim() || el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.getAttribute('title') || byFor(el) || el.closest('label')
    || (el.querySelector('img[alt]:not([alt=""])') ? 'img' : '') || (el.querySelector('svg[aria-label]') ? 'svg' : '');
  const visible = el => !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
  const fields = [...document.querySelectorAll('input, select, textarea')].filter(el => el.type !== 'hidden' && el.getAttribute('aria-hidden') !== 'true' && visible(el));
  return {
    lang: document.documentElement.lang || '',
    h1: [...document.querySelectorAll('h1')].filter(visible).length,
    imgNoAlt: [...document.querySelectorAll('img')].filter(i => !i.hasAttribute('alt')).length,
    unnamed: [...document.querySelectorAll('a[href], button')].filter(visible).filter(el => !named(el)).map(el => el.outerHTML.slice(0, 80)),
    unlabelled: fields.filter(el => !(el.labels && el.labels.length) && !el.getAttribute('aria-label') && !el.getAttribute('aria-labelledby')).map(el => el.outerHTML.slice(0, 80)),
  };
}"""


async def sign_in(page, email):
    if email == 'ADMIN':
        email = os.environ.get('ADMIN_EMAIL', 'admin@soldly.test')
        password = os.environ.get('ADMIN_PASSWORD', 'password')
    else:
        password = 'password'
    await page.goto(BASE + '/login', wait_until='networkidle')
    await page.fill('input[type=email]', email)
    await page.fill('input[type=password]', password)
    await page.click('button[type=submit]')
    try:
        await page.wait_for_function("!location.pathname.startsWith('/login')", timeout=15000)
    except Exception:  # noqa: BLE001 - the report shows "sent to sign-in"
        pass
    await page.wait_for_load_state('networkidle')
    if 'two-factor' in page.url:
        await page.wait_for_selector('input[autocomplete="one-time-code"]')
        await page.fill('input[autocomplete="one-time-code"]', os.environ.get('TWO_FACTOR_CODE', ''))
        await page.keyboard.press('Enter')
        try:
            await page.wait_for_function("!location.pathname.includes('two-factor')", timeout=15000)
        except Exception:  # noqa: BLE001
            pass
        await page.wait_for_load_state('networkidle')


HEADERS = ['x-frame-options', 'content-security-policy', 'permissions-policy']
EDGE_HEADERS = ['strict-transport-security', 'x-content-type-options', 'referrer-policy']  # added by the edge server (https only)
MOBILE = ['/', '/buy', '/sell', '/pricing', '/login']


async def security_headers(browser):
    ctx = await browser.new_context()
    response = await ctx.request.get(BASE + '/')
    wanted = HEADERS + (EDGE_HEADERS if BASE.startswith('https://') else [])
    missing = [h for h in wanted if h not in response.headers]
    await ctx.close()
    return ('Security', '/ (headers)', 'ok' if not missing else 'check', 0, [f'missing {", ".join(missing)}'] if missing else [])


async def mobile(browser):
    ctx = await browser.new_context(viewport={'width': 375, 'height': 812}, is_mobile=True, has_touch=True)
    page = await ctx.new_page()
    rows = []
    for path in MOBILE:
        await page.goto(BASE + path, wait_until='networkidle')
        wide = await page.evaluate('document.documentElement.scrollWidth - window.innerWidth')
        rows.append(('Phone (375 px)', path, 'ok' if wide <= 1 else 'check', 0, [f'scrolls sideways by {wide} px'] if wide > 1 else []))
    await ctx.close()
    return rows


async def run():
    rows = []
    async with async_playwright() as p:
        browser = await p.chromium.launch(executable_path=CHROME, args=['--no-sandbox']) if CHROME else await p.chromium.launch()
        rows.append(await security_headers(browser))
        rows.extend(await mobile(browser))
        for role, (email, paths) in JOURNEYS.items():
            ctx = await browser.new_context(viewport={'width': 1280, 'height': 900})
            page = await ctx.new_page()
            errors = []
            page.on('console', lambda m: errors.append(m.text) if m.type == 'error' else None)
            page.on('pageerror', lambda e: errors.append(str(e)))
            if email:
                await sign_in(page, email)
            for path in paths:
                errors.clear()
                start = time.monotonic()
                try:
                    response = await page.goto(BASE + path, wait_until='networkidle', timeout=30000)
                    status = response.status if response else 0
                    ms = int((time.monotonic() - start) * 1000)
                    found = await page.evaluate(CHECKS)
                except Exception as e:  # noqa: BLE001 - reported, not raised
                    rows.append((role, path, 'error', 0, [str(e)[:120]]))
                    continue
                problems = []
                if status >= 400:
                    problems.append(f'status {status}')
                if page.url.rstrip('/').endswith('/login') and path != '/login':
                    problems.append('sent to sign-in')
                if not found['lang']:
                    problems.append('no page language')
                if found['h1'] != 1:
                    problems.append(f"{found['h1']} main headings")
                if found['imgNoAlt']:
                    problems.append(f"{found['imgNoAlt']} images without alt text")
                if found['unnamed']:
                    problems.append(f"{len(found['unnamed'])} unnamed buttons or links: {found['unnamed'][0]}")
                if found['unlabelled']:
                    problems.append(f"{len(found['unlabelled'])} unlabelled fields: {found['unlabelled'][0]}")
                real = [e for e in errors if 'favicon' not in e and 'Failed to load resource' not in e]
                if real:
                    problems.append(f'console: {real[0][:120]}')
                if ms > 4000:
                    problems.append(f'slow ({ms} ms)')
                rows.append((role, path, 'ok' if not problems else 'check', ms, problems))
            await ctx.close()
        await browser.close()
    return rows


def main():
    rows = asyncio.run(run())
    bad = [r for r in rows if r[2] != 'ok']
    lines = [f'# End-to-end journeys ({BASE})', '', f'{len(rows)} pages, {len(rows) - len(bad)} clean, {len(bad)} to check.', '',
             '| Role | Page | Result | Time | Notes |', '|---|---|---|---|---|']
    for role, path, result, ms, problems in rows:
        lines.append(f"| {role} | `{path}` | {result} | {ms} ms | {'; '.join(problems).replace('|', '/')} |")
    out = '\n'.join(lines) + '\n'
    if len(sys.argv) > 1:
        with open(sys.argv[1], 'w') as f:
            f.write(out)
    print(out)
    sys.exit(1 if any(r[2] == 'error' for r in rows) else 0)


if __name__ == '__main__':
    main()
