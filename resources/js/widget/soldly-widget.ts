/**
 * SoldSolo website widget (Sprint 13.4). One script tag and a div:
 *
 *   <div data-soldly-widget="listings" data-key="pk_live_…"></div>
 *   <script src="https://soldsolo.com.au/widget/v1/soldly.js" async></script>
 *
 * Views: listings (for sale, with search), rent, sold, listing (with data-listing="ID").
 * Everything renders in a Shadow DOM so the site's styles can't break it, in the agency's brand
 * colours and font. ?soldly_listing=ID on the page opens that listing, so listings can be shared.
 */

type Config = {
    agency: string;
    brand: { colour: string; accent: string | null; text_on: string; font: string; font_url: string | null; logo_url: string | null };
    legal: string[];
    consent: string;
    turnstile_site_key: string | null;
};

type Card = {
    id: string;
    status: string;
    headline: string | null;
    address: string;
    price: string;
    bedrooms: number | null;
    bathrooms: number | null;
    car_spaces: number | null;
    photo: { url: string; alt: string } | null;
    next_inspection: string | null;
};

type Inspection = { id: string; starts_at: string; ends_at: string; cancelled: boolean; places_left: number | null };

type Listing = {
    id: string;
    status: string;
    url?: string;
    headline?: string | null;
    description?: string | null;
    price?: { display: string };
    address?: { display: string; latitude: number | null; longitude: number | null };
    bedrooms?: number | null;
    bathrooms?: number | null;
    car_spaces?: number | null;
    photos?: { url: string; alt: string }[];
    highlights?: string[];
    documents_on_request?: boolean;
    inspections?: Inspection[];
};

type Child = Node | string | null | undefined | false;

/** Build an element. Text always goes in as text, never as HTML. */
export function h(tag: string, attrs: Record<string, string | boolean | ((e: Event) => void)> = {}, ...children: Child[]): HTMLElement {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
        if (typeof v === 'function') el.addEventListener(k.replace(/^on/, ''), v);
        else if (v === true) el.setAttribute(k, '');
        else if (v !== false) el.setAttribute(k, v);
    }
    for (const c of children) {
        if (c === null || c === undefined || c === false) continue;
        el.append(typeof c === 'string' ? document.createTextNode(c) : c);
    }

    return el;
}

export function facts(l: { bedrooms?: number | null; bathrooms?: number | null; car_spaces?: number | null }): string {
    return [l.bedrooms ? `${l.bedrooms} bed` : '', l.bathrooms ? `${l.bathrooms} bath` : '', l.car_spaces ? `${l.car_spaces} car` : '']
        .filter(Boolean)
        .join(' · ');
}

export function when(iso: string): string {
    return new Date(iso).toLocaleString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
}

function styles(c: Config): string {
    return `:host{all:initial;display:block;font-family:${c.brand.font};color:#1f2a27;--brand:${c.brand.colour};--on:${c.brand.text_on};line-height:1.5}
*{box-sizing:border-box}button,input,select,textarea{font:inherit}
.btn{background:var(--brand);color:var(--on);border:0;border-radius:999px;min-height:44px;padding:0 18px;font-weight:600;cursor:pointer}
.ghost{background:transparent;color:inherit;border:1px solid #c9d1ce}
.grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));margin-top:16px}
.card{border:1px solid #dde3e1;border-radius:16px;overflow:hidden;background:#fff;text-align:left;padding:0;cursor:pointer;color:inherit}
.card img{width:100%;aspect-ratio:4/3;object-fit:cover;display:block}.card div{padding:12px}
.price{font-weight:700}.muted{color:#5b6764;font-size:.9em}
form.filters{display:flex;flex-wrap:wrap;gap:8px;align-items:end}
label{display:block;font-size:.9em;font-weight:600}input,select,textarea{display:block;margin-top:4px;width:100%;min-height:44px;border:1px solid #c9d1ce;border-radius:12px;padding:8px 12px;background:#fff}
.check{display:flex;gap:8px;align-items:flex-start;font-weight:400}.check input{width:auto;min-height:auto;margin-top:5px}
.gallery{position:relative}.gallery img{width:100%;max-height:480px;object-fit:cover;border-radius:16px}
.status{margin-top:8px}.error{color:#a3271f}.legal{margin-top:24px;font-size:.8em;color:#5b6764}
:focus-visible{outline:3px solid var(--brand);outline-offset:2px}h2,h3{margin:12px 0 4px}`;
}

export class SoldlyWidget {
    private root: ShadowRoot;
    private config: Config | null = null;

    constructor(
        private host: HTMLElement,
        private api: string,
        private key: string,
        private view: string,
        private listingId: string | null,
    ) {
        this.root = host.attachShadow({ mode: 'open' });
    }

    private url(path: string, params: Record<string, string> = {}): string {
        const q = new URLSearchParams({ ...params, key: this.key });

        return `${this.api}${path}?${q.toString()}`;
    }

    private async get<T>(path: string, params: Record<string, string> = {}): Promise<T> {
        const r = await fetch(this.url(path, params), { headers: { Accept: 'application/json' } });
        if (!r.ok)
            throw new Error(r.status === 403 ? 'This widget isn’t set up for this website yet.' : 'Listings couldn’t be loaded. Please try again.');

        return (await r.json()) as T;
    }

    async start(): Promise<void> {
        try {
            this.config = (await this.get<{ data: Config }>('/config')).data;
        } catch (e) {
            this.root.replaceChildren(h('p', { role: 'alert' }, (e as Error).message));

            return;
        }
        if (this.config.brand.font_url && typeof FontFace !== 'undefined') {
            const face = new FontFace('SoldSolo Brand', `url(${this.config.brand.font_url})`);
            void face
                .load()
                .then((f) => document.fonts.add(f))
                .catch(() => undefined);
        }
        const deep = new URLSearchParams(window.location.search).get('soldly_listing');
        if (deep || this.view === 'listing') await this.showListing(deep ?? this.listingId ?? '');
        else await this.showList();
    }

    private frame(...children: Child[]): void {
        const c = this.config as Config;
        this.root.replaceChildren(
            h('style', {}, styles(c)),
            h('div', { part: 'widget' }, ...children, h('div', { class: 'legal' }, ...c.legal.map((l) => h('div', {}, l)))),
        );
    }

    async showList(page = 1, filters: Record<string, string> = {}): Promise<void> {
        const type = this.view === 'rent' ? 'rent' : this.view === 'sold' ? 'sold' : 'buy';
        const status = h('p', { role: 'status', class: 'muted' }, 'Loading…');
        const grid = h('div', { class: 'grid' });
        const form =
            type === 'sold'
                ? null
                : h(
                      'form',
                      {
                          class: 'filters',
                          role: 'search',
                          onsubmit: (e: Event) => {
                              e.preventDefault();
                              const data = new FormData(e.target as HTMLFormElement);
                              const next: Record<string, string> = {};
                              data.forEach((v, k) => {
                                  if (String(v) !== '') next[k] = String(v);
                              });
                              void this.showList(1, next);
                          },
                      },
                      h('label', {}, 'Suburb', h('input', { name: 'suburb', value: filters.suburb ?? '' })),
                      h('label', {}, 'Lowest price', h('input', { name: 'min', inputmode: 'numeric', value: filters.min ?? '' })),
                      h('label', {}, 'Highest price', h('input', { name: 'max', inputmode: 'numeric', value: filters.max ?? '' })),
                      h(
                          'label',
                          {},
                          'Bedrooms',
                          h(
                              'select',
                              { name: 'beds' },
                              ...['', '1', '2', '3', '4', '5'].map((b) =>
                                  h('option', { value: b, selected: (filters.beds ?? '') === b }, b === '' ? 'Any' : `${b}+`),
                              ),
                          ),
                      ),
                      h('button', { class: 'btn', type: 'submit' }, 'Search'),
                  );
        this.frame(h('h2', {}, type === 'sold' ? 'Recently sold' : type === 'rent' ? 'For rent' : 'For sale'), form, status, grid);
        try {
            const res = await this.get<{ data: Card[]; page: number; pages: number; total: number }>('/listings', {
                type,
                page: String(page),
                ...filters,
            });
            status.textContent = res.total === 0 ? 'Nothing matches right now.' : `${res.total} ${res.total === 1 ? 'home' : 'homes'}`;
            for (const c of res.data) {
                grid.append(
                    h(
                        'button',
                        { class: 'card', type: 'button', onclick: () => void this.showListing(c.id) },
                        c.photo ? h('img', { src: c.photo.url, alt: c.photo.alt || c.address, loading: 'lazy' }) : null,
                        h(
                            'div',
                            {},
                            h('div', { class: 'price' }, c.price),
                            h('div', {}, c.address),
                            h('div', { class: 'muted' }, facts(c)),
                            c.next_inspection ? h('div', { class: 'muted' }, `Open ${when(c.next_inspection)}`) : null,
                        ),
                    ),
                );
            }
            if (res.page < res.pages) {
                grid.after(h('button', { class: 'btn ghost', type: 'button', onclick: () => void this.showList(page + 1, filters) }, 'Show more'));
            }
        } catch (e) {
            status.textContent = (e as Error).message;
            status.className = 'error';
        }
    }

    async showListing(id: string): Promise<void> {
        let l: Listing;
        try {
            l = (await this.get<{ data: Listing }>(`/listings/${encodeURIComponent(id)}`)).data;
        } catch {
            this.frame(h('p', { role: 'alert' }, 'That listing isn’t available any more.'), this.backButton());

            return;
        }
        const share = `${window.location.origin}${window.location.pathname}?soldly_listing=${encodeURIComponent(l.id)}`;
        const photos = l.photos ?? [];
        let n = 0;
        const img = photos[0] ? h('img', { src: photos[0].url, alt: photos[0].alt || (l.address?.display ?? '') }) : null;
        const counter = h('span', { class: 'muted', 'aria-live': 'polite' }, photos.length > 1 ? `Photo 1 of ${photos.length}` : '');
        const move = (d: number) => {
            n = (n + d + photos.length) % photos.length;
            if (img) {
                img.setAttribute('src', photos[n].url);
                img.setAttribute('alt', photos[n].alt || '');
            }
            counter.textContent = `Photo ${n + 1} of ${photos.length}`;
        };
        const open = ['active', 'under_offer'].includes(l.status);
        const inspections = (l.inspections ?? []).filter((i) => !i.cancelled);
        this.frame(
            this.backButton(),
            h(
                'div',
                { class: 'gallery' },
                img,
                photos.length > 1
                    ? h(
                          'div',
                          {},
                          h('button', { class: 'btn ghost', type: 'button', onclick: () => move(-1) }, 'Previous photo'),
                          ' ',
                          h('button', { class: 'btn ghost', type: 'button', onclick: () => move(1) }, 'Next photo'),
                          ' ',
                          counter,
                      )
                    : null,
            ),
            h('h2', {}, l.headline ?? l.address?.display ?? ''),
            h('div', { class: 'price' }, l.price?.display ?? ''),
            h('div', {}, l.address?.display ?? ''),
            h('div', { class: 'muted' }, facts(l)),
            l.address?.latitude
                ? h(
                      'a',
                      {
                          href: `https://www.openstreetmap.org/?mlat=${l.address.latitude}&mlon=${l.address.longitude}#map=17/${l.address.latitude}/${l.address.longitude}`,
                          target: '_blank',
                          rel: 'noopener',
                      },
                      'See it on a map',
                  )
                : null,
            ...(l.highlights ?? []).map((x) => h('div', {}, `• ${x}`)),
            h('p', { style: 'white-space:pre-line' }, l.description ?? ''),
            inspections.length > 0 ? h('h3', {}, 'Inspections') : null,
            ...inspections.map((i) =>
                h(
                    'div',
                    {},
                    `${when(i.starts_at)}${i.places_left !== null ? ` · ${i.places_left} places left` : ''} `,
                    open && i.places_left !== 0
                        ? h(
                              'button',
                              { class: 'btn ghost', type: 'button', onclick: (e: Event) => this.bookingForm(e.target as HTMLElement, i) },
                              'Book',
                          )
                        : null,
                ),
            ),
            open ? this.enquiryForm(l) : null,
            h('p', { class: 'muted' }, 'Share: ', h('a', { href: share }, share)),
        );
    }

    private backButton(): HTMLElement | null {
        return this.view === 'listing'
            ? null
            : h('button', { class: 'btn ghost', type: 'button', onclick: () => void this.showList() }, '← All listings');
    }

    private captcha(form: HTMLElement): void {
        const key = this.config?.turnstile_site_key;
        if (!key) return;
        // Turnstile can't render inside a shadow root, so its box sits in the page next to the widget.
        const box = h('div', { slot: 'captcha' });
        this.host.append(box);
        form.append(h('slot', { name: 'captcha' }));
        const w = window as unknown as { turnstile?: { render: (el: HTMLElement, o: Record<string, string>) => void } };
        const render = () => w.turnstile?.render(box, { sitekey: key });
        if (w.turnstile) render();
        else document.head.append(h('script', { src: 'https://challenges.cloudflare.com/turnstile/v0/api.js', async: true, onload: render }));
    }

    private async send(form: HTMLFormElement, path: string, extra: Record<string, unknown>): Promise<void> {
        const status = form.querySelector('[role=status]') as HTMLElement;
        const data: Record<string, unknown> = { ...extra };
        new FormData(form).forEach((v, k) => (data[k] = String(v)));
        const token = (this.host.querySelector('[name="cf-turnstile-response"]') as HTMLInputElement | null)?.value;
        if (token) data['cf-turnstile-response'] = token;
        status.textContent = 'Sending…';
        const r = await fetch(this.url(path), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(data),
        });
        const body = (await r.json().catch(() => ({}))) as { message?: string; errors?: Record<string, string[]> };
        status.className = r.ok ? 'status' : 'status error';
        status.textContent = r.ok
            ? (body.message ?? 'Sent.')
            : (Object.values(body.errors ?? {})[0]?.[0] ?? body.message ?? 'That didn’t send. Please try again.');
        if (r.ok) form.querySelectorAll('button[type=submit]').forEach((b) => b.setAttribute('disabled', ''));
    }

    private enquiryForm(l: Listing): HTMLElement {
        const c = this.config as Config;
        const form = h(
            'form',
            {
                'aria-label': 'Ask the agent',
                onsubmit: (e: Event) => {
                    e.preventDefault();
                    const f = e.target as HTMLFormElement;
                    void this.send(f, '/enquiries', {
                        listing_id: l.id,
                        wants_documents: (f.elements.namedItem('docs') as HTMLInputElement | null)?.checked ?? false,
                        marketing: (f.elements.namedItem('mkt') as HTMLInputElement).checked,
                    });
                },
            },
            h('h3', {}, 'Ask the agent'),
            h('label', {}, 'Name', h('input', { name: 'name', required: true, autocomplete: 'name' })),
            h('label', {}, 'Email', h('input', { name: 'email', type: 'email', required: true, autocomplete: 'email' })),
            h('label', {}, 'Phone (optional)', h('input', { name: 'phone', type: 'tel', autocomplete: 'tel' })),
            h('label', {}, 'Message', h('textarea', { name: 'message', rows: '3' })),
            l.documents_on_request
                ? h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'docs' }), 'Send me the contract and documents')
                : null,
            h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'mkt' }), c.consent),
            h('input', {
                type: 'text',
                name: 'website',
                tabindex: '-1',
                autocomplete: 'off',
                'aria-hidden': 'true',
                style: 'position:absolute;left:-9999px',
            }),
            h('button', { class: 'btn', type: 'submit' }, 'Send'),
            h('p', { role: 'status', class: 'status' }),
        );
        this.captcha(form);

        return form;
    }

    private bookingForm(button: HTMLElement, i: Inspection): void {
        const form = h(
            'form',
            {
                'aria-label': `Book ${when(i.starts_at)}`,
                onsubmit: (e: Event) => {
                    e.preventDefault();
                    void this.send(e.target as HTMLFormElement, `/inspections/${i.id}/bookings`, {});
                },
            },
            h('label', {}, 'Name', h('input', { name: 'name', required: true, autocomplete: 'name' })),
            h('label', {}, 'Email', h('input', { name: 'email', type: 'email', required: true, autocomplete: 'email' })),
            h('label', {}, 'People', h('select', { name: 'people' }, ...['1', '2', '3', '4'].map((p) => h('option', { value: p }, p)))),
            h('button', { class: 'btn', type: 'submit' }, 'Book my place'),
            h('p', { role: 'status', class: 'status' }),
        );
        button.replaceWith(form);
        (form.querySelector('input') as HTMLInputElement).focus();
        this.captcha(form);
    }
}

/** Mount every widget on the page. */
export function boot(scriptSrc: string | null): void {
    const base = scriptSrc ? new URL(scriptSrc).origin : window.location.origin;
    document.querySelectorAll<HTMLElement>('[data-soldly-widget]').forEach((el) => {
        if (el.shadowRoot) return;
        const key = el.dataset.key ?? '';
        void new SoldlyWidget(el, `${base}/api/widget/v1`, key, el.dataset.soldlyWidget ?? 'listings', el.dataset.listing ?? null).start();
    });
}

if (typeof document !== 'undefined' && !(window as unknown as { __soldlyTest?: boolean }).__soldlyTest) {
    const src =
        (document.currentScript as HTMLScriptElement | null)?.src ??
        document.querySelector<HTMLScriptElement>('script[src*="/widget/v1/soldly.js"]')?.src ??
        null;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => boot(src));
    else boot(src);
}
