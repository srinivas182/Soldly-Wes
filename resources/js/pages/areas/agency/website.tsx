import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StorefrontTabs } from '@/components/soldly/storefront-tabs';
import BackOfficeShell from '@/layouts/back-office-shell';

export type WebsiteProps = {
    keys: { id: number; key: string; domains: string[]; last_used_at: string | null }[];
    scriptUrl: string;
    apiUrl: string;
    mainSite: { main_site: 'storefront' | 'website'; website_listing_url: string | null; storefront_url: string | null };
    wordpressKey: string | null;
    pluginUrl: string;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const solid = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50';
const ghost = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium';
const code = 'bg-brand-cream mt-2 block overflow-x-auto rounded-xl p-3 text-xs leading-relaxed';

export function snippet(scriptUrl: string, key: string, view = 'listings'): string {
    return `<div data-soldly-widget="${view}" data-key="${key}"></div>\n<script src="${scriptUrl}" async></script>`;
}

function Copy({ text, label }: { text: string; label: string }) {
    const [done, setDone] = useState(false);

    return (
        <>
            <button type="button" className={ghost} onClick={() => void navigator.clipboard?.writeText(text).then(() => setDone(true))}>
                {label}
            </button>
            <span role="status" className="text-brand-muted ml-2 text-xs">
                {done ? 'Copied.' : ''}
            </span>
        </>
    );
}

/** Your website (Sprint 13.4): the widget, the WordPress plugin and the main address. */
export default function Website({ keys, scriptUrl, mainSite, wordpressKey, pluginUrl }: WebsiteProps) {
    const add = useForm({ domains: [''] as string[] });
    const main = useForm({ main_site: mainSite.main_site, website_listing_url: mainSite.website_listing_url ?? '' });
    const [view, setView] = useState('listings');
    const errors = add.errors as Record<string, string>;

    return (
        <BackOfficeShell area="agency" title="Your website">
            <PageHeader
                title="Storefront"
                description="Show your listings on your own website, take enquiries and bookings there, and choose which site search engines treat as the main one."
            />
            <StorefrontTabs current="Your website" />
            <FlashStatus />

            <SectionCard title="Website widget">
                <p className="text-sm">
                    Works on any site that lets you paste code: Wix, Squarespace, Webflow, WordPress and others. It uses your brand colours and fonts,
                    and enquiries and bookings come straight to your inbox.
                </p>
                {keys.map((k) => (
                    <div key={k.id} className="border-brand-line mt-4 rounded-xl border p-3">
                        <p className="text-sm">
                            Works on {k.domains.join(', ')}
                            {k.last_used_at ? ` · last used ${new Date(k.last_used_at).toLocaleDateString()}` : ' · not used yet'}
                        </p>
                        <label className="mt-2 block text-sm font-medium">
                            What to show
                            <select className={field} value={view} onChange={(e) => setView(e.target.value)}>
                                <option value="listings">Listings for sale, with search</option>
                                <option value="rent">Listings for rent</option>
                                <option value="sold">Recently sold</option>
                                <option value="listing">One listing (add data-listing="ID")</option>
                            </select>
                        </label>
                        <pre className={code}>{snippet(scriptUrl, k.key, view)}</pre>
                        <div className="mt-2 flex flex-wrap items-center gap-2">
                            <Copy text={snippet(scriptUrl, k.key, view)} label="Copy snippet" />
                            <button
                                type="button"
                                className="text-tone-red-fg min-h-11 px-2 text-sm underline"
                                onClick={() => {
                                    if (window.confirm('Switch this key off? The widget stops showing on those sites.'))
                                        router.delete(`/agency/website/keys/${k.id}`, { preserveScroll: true });
                                }}
                            >
                                Switch off
                            </button>
                        </div>
                    </div>
                ))}
                <form
                    className="mt-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        add.post('/agency/website/keys', { preserveScroll: true, onSuccess: () => add.reset() });
                    }}
                >
                    <label className="block text-sm font-medium">
                        {keys.length === 0 ? 'Your website address' : 'Add a key for another website'}
                        <input
                            className={field}
                            value={add.data.domains[0]}
                            onChange={(e) => add.setData('domains', [e.target.value])}
                            placeholder="harbourrealty.com.au"
                        />
                        <span className="text-brand-muted block text-xs font-normal">
                            The widget only works there (and on www.). Use *.example.com.au for every subdomain.
                        </span>
                        <InputError message={errors['domains.0'] ?? errors.domains} />
                    </label>
                    <button type="submit" className={`${solid} mt-3`} disabled={add.processing}>
                        Make a widget key
                    </button>
                </form>
            </SectionCard>

            <SectionCard title="WordPress" className="mt-6">
                <ol className="list-decimal space-y-1 pl-5 text-sm">
                    <li>
                        <a href={pluginUrl} className="underline">
                            Download the SoldSolo Listings plugin
                        </a>{' '}
                        and upload it in WordPress (Plugins, Add New, Upload).
                    </li>
                    <li>Make a WordPress key below and paste it into Settings, SoldSolo Listings.</li>
                    <li>Choose the page your listings go on. Each listing becomes a real page on your site, kept up to date within seconds.</li>
                </ol>
                {wordpressKey ? (
                    <div role="alert" className="bg-tone-amber-bg text-tone-amber-fg mt-3 rounded-xl p-3 text-sm">
                        <p className="font-semibold">Copy this key now. It won't be shown again.</p>
                        <p className="mt-1 break-all">
                            <code>{wordpressKey}</code>
                        </p>
                        <div className="mt-2">
                            <Copy text={wordpressKey} label="Copy key" />
                        </div>
                    </div>
                ) : (
                    <button
                        type="button"
                        className={`${solid} mt-3`}
                        onClick={() => router.post('/agency/website/wordpress-key', {}, { preserveScroll: true })}
                    >
                        Make a WordPress key
                    </button>
                )}
                <p className="text-brand-muted mt-2 text-xs">The key shows as "WordPress site" on Partners and API, where you can switch it off.</p>
            </SectionCard>

            <SectionCard title="Each listing's main address" className="mt-6">
                <form
                    className="space-y-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        main.put('/agency/website/main-site', { preserveScroll: true });
                    }}
                >
                    <fieldset className="text-sm">
                        <legend className="sr-only">Main address</legend>
                        <label className="flex items-start gap-2">
                            <input
                                type="radio"
                                className="mt-1"
                                checked={main.data.main_site === 'storefront'}
                                onChange={() => main.setData('main_site', 'storefront')}
                            />
                            <span>
                                My SoldSolo storefront{mainSite.storefront_url ? ` (${mainSite.storefront_url})` : ''}. Pages on my website point
                                search engines to it.
                            </span>
                        </label>
                        <label className="mt-2 flex items-start gap-2">
                            <input
                                type="radio"
                                className="mt-1"
                                checked={main.data.main_site === 'website'}
                                onChange={() => main.setData('main_site', 'website')}
                            />
                            <span>My own website. My SoldSolo pages point search engines to it.</span>
                        </label>
                    </fieldset>
                    {main.data.main_site === 'website' && (
                        <label className="block text-sm font-medium">
                            My website's listing address
                            <input
                                className={field}
                                value={main.data.website_listing_url}
                                onChange={(e) => main.setData('website_listing_url', e.target.value)}
                                placeholder="https://harbourrealty.com.au/listings/{id}"
                            />
                            <InputError message={main.errors.website_listing_url} />
                        </label>
                    )}
                    <p className="text-brand-muted text-xs">Either way, a listing is never marked as a copy by search engines.</p>
                    <button type="submit" className={solid} disabled={main.processing}>
                        Save
                    </button>
                </form>
            </SectionCard>
        </BackOfficeShell>
    );
}
