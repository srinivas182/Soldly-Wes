import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { MarketingTabs } from '@/components/soldly/marketing-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface AdRow {
    id: number;
    goal: string;
    goal_label: string;
    headline: string;
    status: string;
    status_label: string;
    test_mode: boolean;
    platforms: string[];
    budget: number;
    starts_on: string;
    ends_on: string;
    account: string;
    agent: string | null;
    listing: string | null;
    results: { reach: number; clicks: number; landed: number; enquiries: number; bookings: number; cost: number; per_enquiry: number | null };
    margin: number;
}

export interface AdsListProps {
    ads: AdRow[];
    can_approve: boolean;
    accounts: Record<string, { platform: string; account_id: string; status: string }> | null;
    soldly_ready: { meta: boolean; google: boolean };
    margin: number;
    listings: { id: string; address: string }[];
}

export interface AdDetailProps {
    ad: AdRow & {
        creative: { headline?: string; text?: string; description?: string; long_headline?: string; images: Record<string, string> };
        audience: { radius_km?: number; retarget?: boolean; contacts?: boolean; place?: string };
        error: string | null;
        destination: string;
    };
    platforms: Record<string, string>;
    can_approve: boolean;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const day = (d: string) => new Date(`${d}T00:00:00`).toLocaleDateString('en-AU', { day: 'numeric', month: 'short' });

/** Reach, clicks, visits, enquiries, bookings and cost per enquiry. */
export function AdResults({ r }: { r: AdRow['results'] }) {
    return (
        <p className="text-brand-muted text-sm">
            {r.reach.toLocaleString('en-AU')} reached · {r.clicks} clicks · {r.landed} visits · {r.enquiries} enquiries · {r.bookings} bookings · $
            {r.cost.toLocaleString('en-AU')}
            {r.per_enquiry !== null ? ` ($${r.per_enquiry} an enquiry)` : ''}
        </p>
    );
}

function OwnAccounts({ accounts }: { accounts: NonNullable<AdsListProps['accounts']> }) {
    const [open, setOpen] = useState<'meta' | 'google' | null>(null);
    const [data, setData] = useState<Record<string, string>>({});
    const fields: Record<'meta' | 'google', [string, string][]> = {
        meta: [
            ['account_id', 'Ad account ID'],
            ['page_id', 'Facebook Page ID'],
            ['token', 'System user access token'],
        ],
        google: [
            ['account_id', 'Customer ID'],
            ['manager_id', 'Manager account ID (optional)'],
            ['developer_token', 'Developer token'],
            ['client_id', 'OAuth client ID'],
            ['client_secret', 'OAuth client secret'],
            ['refresh_token', 'Refresh token'],
        ],
    };

    return (
        <SectionCard title="Your own ad accounts (optional)">
            <p className="text-sm">
                By default ads run through Soldly’s accounts and the spend goes on your invoice. Connect your own and the platform bills you directly.
            </p>
            <ul className="mt-3 grid gap-2 text-sm">
                {(['meta', 'google'] as const).map((p) => (
                    <li key={p} className="flex flex-wrap items-center justify-between gap-2">
                        <span>
                            {p === 'meta' ? 'Facebook and Instagram' : 'Google'}
                            {accounts[p] && <span className="text-brand-muted"> · your account {accounts[p].account_id}</span>}
                        </span>
                        {accounts[p] ? (
                            <button
                                type="button"
                                className={ghost}
                                onClick={() => router.delete(`/agency/ad-accounts/${p}`, { preserveScroll: true })}
                            >
                                Use Soldly’s account
                            </button>
                        ) : (
                            <button type="button" className={ghost} onClick={() => setOpen(open === p ? null : p)}>
                                Connect my own
                            </button>
                        )}
                    </li>
                ))}
            </ul>
            {open && (
                <form
                    className="mt-3 grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.put(`/agency/ad-accounts/${open}`, data, { preserveScroll: true, onSuccess: () => setOpen(null) });
                    }}
                >
                    {fields[open].map(([k, label]) => (
                        <label key={k} className="text-sm">
                            {label}
                            <input
                                className={field}
                                autoComplete="off"
                                value={data[k] ?? ''}
                                onChange={(e) => setData({ ...data, [k]: e.target.value })}
                            />
                        </label>
                    ))}
                    <div>
                        <button type="submit" className={button}>
                            Connect
                        </button>
                    </div>
                </form>
            )}
        </SectionCard>
    );
}

/** Ads: promote a listing or yourself, and how each ad is going (Sprint 33.8). */
export function AdsList({ area, ads, can_approve, accounts, soldly_ready, margin, listings }: AdsListProps & { area: 'agent' | 'agency' }) {
    const [listing, setListing] = useState(listings[0]?.id ?? '');
    const promote = (id: string | null) => router.post(`/${area}/ads`, id ? { listing: id } : {});
    const waiting = ads.filter((a) => a.status === 'waiting');

    return (
        <BackOfficeShell area={area} title="Ads">
            {/* Sprint 61.1 (QA v13): Ads is a Brand and marketing tab for the agency, so it keeps the heading and tabs. */}
            <PageHeader
                title={area === 'agency' ? 'Brand and marketing' : 'Ads'}
                description="Facebook, Instagram and Google ads for your listings and for you. AI writes them; nothing is spent until a principal approves."
                actions={
                    <Link href={`/${area}/campaigns`} className={ghost}>
                        Campaigns
                    </Link>
                }
            />
            {area === 'agency' && <MarketingTabs current="Ads" />}
            <FlashStatus />
            {!soldly_ready.meta && !soldly_ready.google && (
                <p className="bg-tone-orange-bg text-tone-orange-fg mb-4 rounded-xl p-3 text-sm">
                    Test mode: Soldly’s ad accounts are waiting for Meta and Google approval. You can make and approve ads and see the plan, but
                    nothing runs or is spent yet.
                </p>
            )}
            {can_approve && waiting.length > 0 && (
                <p className="bg-tone-orange-bg text-tone-orange-fg mb-4 rounded-xl p-3 text-sm">{waiting.length} waiting for you to approve.</p>
            )}
            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <SectionCard title="Your ads">
                    {ads.length === 0 ? (
                        <p className="text-brand-muted text-sm">No ads yet.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {ads.map((a) => (
                                <li key={a.id} className="py-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <Link href={`/${area}/ads/${a.id}`} className="font-medium underline">
                                            {a.headline || a.goal_label}
                                        </Link>
                                        <span className="text-sm">
                                            {a.status_label}
                                            {a.test_mode && a.status === 'live' ? ' (test mode)' : ''}
                                        </span>
                                    </div>
                                    <p className="text-brand-muted text-sm">
                                        {a.listing ?? `For ${a.agent ?? 'an agent'}`} · ${a.budget} · {day(a.starts_on)} to {day(a.ends_on)}
                                    </p>
                                    {['live', 'paused', 'ended'].includes(a.status) && <AdResults r={a.results} />}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
                <div className="grid content-start gap-5">
                    <SectionCard title="Promote">
                        {listings.length > 0 && (
                            <div className="flex flex-wrap items-end gap-2">
                                <label className="text-sm font-medium">
                                    More buyers for a listing
                                    <select className={field} value={listing} onChange={(e) => setListing(e.target.value)}>
                                        {listings.map((l) => (
                                            <option key={l.id} value={l.id}>
                                                {l.address}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <button type="button" className={button} onClick={() => promote(listing)}>
                                    Promote this listing
                                </button>
                            </div>
                        )}
                        <div className="mt-3">
                            <button type="button" className={ghost} onClick={() => promote(null)}>
                                More appraisal requests for me
                            </button>
                        </div>
                        <p className="text-brand-muted mt-3 text-xs">
                            Spend is added to your agency’s invoice with Soldly’s {margin}% fee, unless your agency connected its own ad account.
                        </p>
                    </SectionCard>
                    {accounts && <OwnAccounts accounts={accounts} />}
                </div>
            </div>
        </BackOfficeShell>
    );
}

/** One ad: the pictures in every size, the words, budget and dates, audience, approval and results. */
export function AdDetail({ area, ad, platforms, can_approve }: AdDetailProps & { area: 'agent' | 'agency' }) {
    const editable = ad.status === 'draft' || ad.status === 'rejected';
    const form = useForm({
        budget: ad.budget,
        starts_on: ad.starts_on,
        ends_on: ad.ends_on,
        platforms: ad.platforms,
        headline: ad.creative.headline ?? '',
        text: ad.creative.text ?? '',
        description: ad.creative.description ?? '',
        radius_km: ad.audience.radius_km ?? 15,
        retarget: !!ad.audience.retarget,
        contacts: !!ad.audience.contacts,
    });
    const [reason, setReason] = useState('');
    const base = `/${area}/ads/${ad.id}`;
    const post = (path: string, data: Record<string, string | boolean> = {}) => router.post(`${base}${path}`, data, { preserveScroll: true });

    return (
        <BackOfficeShell area={area} title="Ad">
            <PageHeader
                title={ad.goal_label}
                description={`${ad.listing ?? `For ${ad.agent ?? 'an agent'}`} · ${ad.status_label}${ad.test_mode && ad.status === 'live' ? ' (test mode: not spending)' : ''}`}
                actions={
                    <Link href={`/${area}/ads`} className={ghost}>
                        All ads
                    </Link>
                }
            />
            <FlashStatus />
            {ad.error && <p className="bg-tone-red-bg text-tone-red-fg mb-4 rounded-xl p-3 text-sm">{ad.error}</p>}
            {['live', 'paused', 'ended'].includes(ad.status) && (
                <SectionCard title="Results" className="mb-5">
                    <AdResults r={ad.results} />
                    {ad.status !== 'ended' && (
                        <button type="button" className={`${ghost} mt-3`} onClick={() => post('/running', { running: ad.status !== 'live' })}>
                            {ad.status === 'live' ? 'Pause' : 'Start again'}
                        </button>
                    )}
                </SectionCard>
            )}
            <div className="grid gap-5 xl:grid-cols-[1fr_1.1fr]">
                <SectionCard title="How it looks">
                    {Object.keys(ad.creative.images).length === 0 ? (
                        <p className="text-brand-muted text-sm">No picture yet: an appraisal ad uses the photo from your latest sale.</p>
                    ) : (
                        <div className="grid grid-cols-2 gap-3">
                            {Object.entries(ad.creative.images).map(([size, url]) => (
                                <figure key={size}>
                                    <img src={url} alt={`The ad, ${size} size`} className="border-brand-line w-full rounded-lg border" />
                                    <figcaption className="text-brand-muted mt-1 text-xs capitalize">{size}</figcaption>
                                </figure>
                            ))}
                        </div>
                    )}
                    <p className="text-brand-muted mt-3 text-xs">
                        Clicks go to{' '}
                        <a href={ad.destination} className="underline" target="_blank" rel="noreferrer">
                            {ad.listing ? 'the listing' : 'your booking page'}
                        </a>
                        .
                    </p>
                </SectionCard>
                <SectionCard title="The ad">
                    <form
                        className="grid gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.put(base, { preserveScroll: true });
                        }}
                    >
                        <fieldset disabled={!editable} className="grid gap-3">
                            <label className="text-sm font-medium">
                                Headline
                                <input
                                    className={field}
                                    maxLength={40}
                                    value={form.data.headline}
                                    onChange={(e) => form.setData('headline', e.target.value)}
                                />
                                <InputError message={form.errors.headline} />
                            </label>
                            <label className="text-sm font-medium">
                                Words
                                <textarea
                                    className={field}
                                    rows={3}
                                    maxLength={500}
                                    value={form.data.text}
                                    onChange={(e) => form.setData('text', e.target.value)}
                                />
                            </label>
                            <label className="text-sm font-medium">
                                Short description
                                <input
                                    className={field}
                                    maxLength={90}
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                />
                            </label>
                            <div className="grid grid-cols-3 gap-3">
                                <label className="text-sm font-medium">
                                    Budget ($)
                                    <input
                                        type="number"
                                        min={50}
                                        className={field}
                                        value={form.data.budget}
                                        onChange={(e) => form.setData('budget', Number(e.target.value))}
                                    />
                                </label>
                                <label className="text-sm font-medium">
                                    From
                                    <input
                                        type="date"
                                        className={field}
                                        value={form.data.starts_on}
                                        onChange={(e) => form.setData('starts_on', e.target.value)}
                                    />
                                </label>
                                <label className="text-sm font-medium">
                                    To
                                    <input
                                        type="date"
                                        className={field}
                                        value={form.data.ends_on}
                                        onChange={(e) => form.setData('ends_on', e.target.value)}
                                    />
                                    <InputError message={form.errors.ends_on ?? form.errors.budget} />
                                </label>
                            </div>
                            <fieldset className="text-sm">
                                <legend className="font-medium">Where</legend>
                                {Object.entries(platforms).map(([k, label]) => (
                                    <label key={k} className="mt-1 flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            checked={form.data.platforms.includes(k)}
                                            onChange={(e) =>
                                                form.setData(
                                                    'platforms',
                                                    e.target.checked ? [...form.data.platforms, k] : form.data.platforms.filter((p) => p !== k),
                                                )
                                            }
                                        />
                                        {label}
                                    </label>
                                ))}
                            </fieldset>
                            <fieldset className="text-sm">
                                <legend className="font-medium">Who sees it</legend>
                                <label className="mt-1 block">
                                    People within this many km of {ad.audience.place || 'the area'} (15 or more for property ads)
                                    <input
                                        type="number"
                                        min={15}
                                        max={80}
                                        className={field}
                                        value={form.data.radius_km}
                                        onChange={(e) => form.setData('radius_km', Number(e.target.value))}
                                    />
                                </label>
                                <label className="mt-2 flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={form.data.retarget}
                                        onChange={(e) => form.setData('retarget', e.target.checked)}
                                    />
                                    People who visited the listing or your site
                                </label>
                                <label className="mt-1 flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={form.data.contacts}
                                        onChange={(e) => form.setData('contacts', e.target.checked)}
                                    />
                                    Your contacts who agreed to marketing (sent to Facebook only as scrambled, hashed emails)
                                </label>
                            </fieldset>
                        </fieldset>
                        {editable && (
                            <div className="flex flex-wrap gap-2">
                                <button type="submit" className={ghost} disabled={form.processing}>
                                    Save
                                </button>
                                <button type="button" className={ghost} onClick={() => post('/rewrite')}>
                                    Write it again
                                </button>
                                <button
                                    type="button"
                                    className={button}
                                    onClick={() => form.put(base, { preserveScroll: true, onSuccess: () => post('/submit') })}
                                >
                                    {can_approve ? 'Approve and run' : 'Send for approval'}
                                </button>
                            </div>
                        )}
                    </form>
                    {can_approve && ad.status === 'waiting' && (
                        <div className="mt-4 grid gap-2">
                            <button type="button" className={button} onClick={() => post('/approve')}>
                                Approve: ${ad.budget} from {day(ad.starts_on)} to {day(ad.ends_on)}
                            </button>
                            <label className="text-sm">
                                Or send it back with a note
                                <input className={field} value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} />
                            </label>
                            <div>
                                <button type="button" className={ghost} disabled={reason.trim() === ''} onClick={() => post('/reject', { reason })}>
                                    Send back
                                </button>
                            </div>
                        </div>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
