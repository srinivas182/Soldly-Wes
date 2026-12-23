import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { IntegrationTabs } from '@/components/soldly/link-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { PasswordInput } from '@/components/ui/password-input';
import BackOfficeShell from '@/layouts/back-office-shell';

type Run = {
    id: number;
    at: string;
    result: string;
    listings: number;
    changed: number;
    message: string | null;
    problems: { listing: string; address: string; problems: string[] }[];
    seconds: number | null;
};

export type Feed = {
    id: number;
    name: string;
    format: string;
    schedule: string;
    delivery: string;
    filters: { statuses?: string[]; categories?: string[]; office_ids?: number[]; include_sold?: boolean; established?: boolean };
    status: string;
    last_run_at: string | null;
    next_run_at: string | null;
    server: { host: string; port: number | null; username: string; directory: string; zip_images: boolean } | null;
    pull_url: string;
    runs: Run[];
};

export type FeedsProps = {
    feeds: Feed[];
    formats: Record<string, string>;
    overseas_formats?: string[];
    categories: string[];
    offices: { id: number; name: string }[];
    rate: { rate: number; date: string | null };
    sftp: boolean;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const solid = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50';
const ghost = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium';
const schedules: Record<string, string> = { every15: 'Every 15 minutes', hourly: 'Every hour', daily: 'Once a day' };
const deliveries: Record<string, string> = { pull: 'They collect it from a private address', sftp: 'Upload by SFTP', ftps: 'Upload by FTPS' };

function FeedForm({ feed, props, onDone }: { feed?: Feed; props: FeedsProps; onDone?: () => void }) {
    const form = useForm({
        name: feed?.name ?? '',
        format: feed?.format ?? 'reaxml',
        statuses: feed?.filters.statuses ?? ['active', 'under_offer'],
        categories: feed?.filters.categories ?? [],
        office_ids: feed?.filters.office_ids ?? [],
        include_sold: feed?.filters.include_sold ?? false,
        established: feed?.filters.established ?? false,
        schedule: feed?.schedule ?? 'hourly',
        delivery: feed?.delivery ?? 'pull',
        settings: {
            host: feed?.server?.host ?? '',
            port: feed?.server?.port ?? '',
            username: feed?.server?.username ?? '',
            password: '',
            directory: feed?.server?.directory ?? '',
            zip_images: feed?.server?.zip_images ?? false,
        },
    });
    const errors = form.errors as Record<string, string>;
    const set = (key: keyof typeof form.data.settings, value: string | boolean) => form.setData('settings', { ...form.data.settings, [key]: value });

    return (
        <form
            className="grid gap-4 sm:grid-cols-2"
            onSubmit={(e) => {
                e.preventDefault();
                const opts = { preserveScroll: true, onSuccess: () => onDone?.() };
                if (feed) form.put(`/agency/feeds/${feed.id}`, opts);
                else form.post('/agency/feeds', opts);
            }}
        >
            <label className="block text-sm font-medium">
                Name
                <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="Our website" />
                <InputError message={errors.name} />
            </label>
            <label className="block text-sm font-medium">
                Format
                <select className={field} value={form.data.format} onChange={(e) => form.setData('format', e.target.value)}>
                    {Object.entries(props.formats).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
                {form.data.format === 'juwai' && (
                    <span className="text-brand-muted block text-xs font-normal">
                        Prices go in US dollars at the Reserve Bank's rate (1 AUD = {props.rate.rate} USD
                        {props.rate.date ? ` on ${props.rate.date}` : ''}). Homes for sale only.
                    </span>
                )}
            </label>
            <fieldset className="text-sm">
                <legend className="font-medium">Listings</legend>
                {[
                    ['active', 'For sale and for rent'],
                    ['under_offer', 'Under offer'],
                ].map(([k, v]) => (
                    <label key={k} className="mt-1 flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.statuses.includes(k)}
                            onChange={(e) =>
                                form.setData('statuses', e.target.checked ? [...form.data.statuses, k] : form.data.statuses.filter((x) => x !== k))
                            }
                        />
                        {v}
                    </label>
                ))}
                {(props.overseas_formats ?? []).includes(form.data.format) && (
                    <label className="mt-1 flex items-start gap-2">
                        <input
                            type="checkbox"
                            className="mt-0.5 size-4"
                            checked={form.data.established}
                            onChange={(e) => form.setData('established', e.target.checked)}
                        />
                        <span>
                            Include established homes. Foreign buyers generally can’t buy them until 30 June 2029, so overseas feeds send new homes,
                            off-the-plan and land unless you choose this.
                        </span>
                    </label>
                )}
                {!(props.overseas_formats ?? []).includes(form.data.format) && (
                    <label className="mt-1 flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.include_sold}
                            onChange={(e) => form.setData('include_sold', e.target.checked)}
                        />
                        Sold and leased (for 30 days)
                    </label>
                )}
                <span className="text-brand-muted block text-xs">
                    Withdrawn listings stay in, marked withdrawn, for 30 days so the receiver takes them down.
                </span>
            </fieldset>
            <fieldset className="text-sm">
                <legend className="font-medium">Only these kinds (none ticked: all)</legend>
                <div className="mt-1 flex flex-wrap gap-x-4">
                    {props.categories.map((c) => (
                        <label key={c} className="mt-1 flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.categories.includes(c)}
                                onChange={(e) =>
                                    form.setData(
                                        'categories',
                                        e.target.checked ? [...form.data.categories, c] : form.data.categories.filter((x) => x !== c),
                                    )
                                }
                            />
                            {c.replace('_', ' ')}
                        </label>
                    ))}
                </div>
                {props.offices.length > 1 && (
                    <div className="mt-2">
                        <span className="font-medium">Only these offices</span>
                        {props.offices.map((o) => (
                            <label key={o.id} className="mt-1 flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={form.data.office_ids.includes(o.id)}
                                    onChange={(e) =>
                                        form.setData(
                                            'office_ids',
                                            e.target.checked ? [...form.data.office_ids, o.id] : form.data.office_ids.filter((x) => x !== o.id),
                                        )
                                    }
                                />
                                {o.name}
                            </label>
                        ))}
                    </div>
                )}
            </fieldset>
            <label className="block text-sm font-medium">
                How often
                <select className={field} value={form.data.schedule} onChange={(e) => form.setData('schedule', e.target.value)}>
                    {Object.entries(schedules).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <label className="block text-sm font-medium">
                How it gets there
                <select className={field} value={form.data.delivery} onChange={(e) => form.setData('delivery', e.target.value)}>
                    {Object.entries(deliveries).map(([k, v]) => (
                        <option key={k} value={k} disabled={k === 'sftp' && !props.sftp}>
                            {v}
                            {k === 'sftp' && !props.sftp ? ' (coming soon)' : ''}
                        </option>
                    ))}
                </select>
            </label>
            {form.data.delivery !== 'pull' && (
                <fieldset className="grid gap-3 sm:col-span-2 sm:grid-cols-3">
                    <legend className="text-sm font-medium">The receiving server</legend>
                    <label className="block text-sm">
                        Server
                        <input
                            className={field}
                            value={form.data.settings.host}
                            onChange={(e) => set('host', e.target.value)}
                            placeholder="ftp.example.com.au"
                        />
                        <InputError message={errors['settings.host']} />
                    </label>
                    <label className="block text-sm">
                        Port
                        <input
                            className={field}
                            inputMode="numeric"
                            value={form.data.settings.port}
                            onChange={(e) => set('port', e.target.value)}
                            placeholder={form.data.delivery === 'sftp' ? '22' : '21'}
                        />
                    </label>
                    <label className="block text-sm">
                        Folder
                        <input
                            className={field}
                            value={form.data.settings.directory}
                            onChange={(e) => set('directory', e.target.value)}
                            placeholder="/incoming"
                        />
                    </label>
                    <label className="block text-sm">
                        Username
                        <input
                            className={field}
                            value={form.data.settings.username}
                            onChange={(e) => set('username', e.target.value)}
                            autoComplete="off"
                        />
                    </label>
                    <label className="block text-sm">
                        Password
                        <PasswordInput
                            className={field}
                            value={form.data.settings.password}
                            onChange={(e) => set('password', e.target.value)}
                            autoComplete="new-password"
                            placeholder={feed ? 'Leave blank to keep' : ''}
                        />
                    </label>
                    <label className="mt-6 flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.settings.zip_images}
                            onChange={(e) => set('zip_images', e.target.checked)}
                        />
                        Also upload a ZIP of the photos
                    </label>
                </fieldset>
            )}
            <div className="sm:col-span-2">
                <button type="submit" className={solid} disabled={form.processing}>
                    {feed ? 'Save' : 'Add feed'}
                </button>
            </div>
        </form>
    );
}

function FeedCard({ feed, props }: { feed: Feed; props: FeedsProps }) {
    const [editing, setEditing] = useState(false);
    const last = feed.runs[0];

    return (
        <SectionCard title={feed.name} className="mt-6">
            <p className="text-sm">
                {props.formats[feed.format]} · {schedules[feed.schedule]} · {deliveries[feed.delivery]}
                {feed.server && ` (${feed.server.host})`}
            </p>
            <p className={`mt-1 text-sm ${feed.status === 'failing' ? 'text-tone-red-fg' : 'text-brand-muted'}`}>
                {feed.status === 'paused'
                    ? 'Paused.'
                    : feed.status === 'failing'
                      ? `Failing: ${last?.message ?? ''}`
                      : last
                        ? `Last run ${new Date(last.at).toLocaleString()}: ${last.listings} listings, ${last.changed} changed.`
                        : 'Not run yet.'}
            </p>
            {feed.delivery === 'pull' && (
                <p className="mt-2 text-sm break-all">
                    Private address: <code className="text-xs">{feed.pull_url}</code>
                </p>
            )}
            <div className="mt-3 flex flex-wrap gap-2">
                <button type="button" className={ghost} onClick={() => router.post(`/agency/feeds/${feed.id}/run`, {}, { preserveScroll: true })}>
                    Run now
                </button>
                <button
                    type="button"
                    className={ghost}
                    onClick={() => router.post(`/agency/feeds/${feed.id}/pause`, { paused: feed.status !== 'paused' }, { preserveScroll: true })}
                >
                    {feed.status === 'paused' ? 'Switch back on' : 'Pause'}
                </button>
                <button type="button" className={ghost} onClick={() => setEditing(!editing)} aria-expanded={editing}>
                    Change
                </button>
                {feed.delivery === 'pull' && (
                    <button
                        type="button"
                        className={ghost}
                        onClick={() => router.post(`/agency/feeds/${feed.id}/token`, {}, { preserveScroll: true })}
                    >
                        New address
                    </button>
                )}
                <button
                    type="button"
                    className="text-tone-red-fg min-h-11 px-2 text-sm underline"
                    onClick={() => {
                        if (window.confirm(`Remove the ${feed.name} feed?`)) router.delete(`/agency/feeds/${feed.id}`, { preserveScroll: true });
                    }}
                >
                    Remove
                </button>
            </div>
            {editing && (
                <div className="mt-4">
                    <FeedForm feed={feed} props={props} onDone={() => setEditing(false)} />
                </div>
            )}
            {feed.runs.length > 0 && (
                <details className="mt-4">
                    <summary className="cursor-pointer text-sm font-medium">Run log</summary>
                    <ul className="divide-brand-line mt-2 divide-y text-sm">
                        {feed.runs.map((r) => (
                            <li key={r.id} className="py-2">
                                <span className={r.result === 'failed' ? 'text-tone-red-fg' : ''}>
                                    {new Date(r.at).toLocaleString()}:{' '}
                                    {r.result === 'ok'
                                        ? `${r.listings} listings, ${r.changed} changed${r.seconds !== null ? `, ${r.seconds}s` : ''}`
                                        : 'failed'}
                                </span>
                                {r.message && <span className="text-brand-muted block">{r.message}</span>}
                                {r.problems.length > 0 && (
                                    <ul className="text-tone-amber-fg mt-1 list-disc pl-5">
                                        {r.problems.map((p) => (
                                            <li key={p.listing}>
                                                Left out {p.address}: {p.problems.join(' ')}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </SectionCard>
    );
}

/** Scheduled feeds (Sprint 13.3): a complete file of listings, on a schedule. */
export default function Feeds(props: FeedsProps) {
    return (
        <BackOfficeShell area="agency" title="Scheduled feeds">
            <PageHeader
                title="Scheduled feeds"
                description="A complete file of your listings on a schedule, for your website or any system that can't use the API. Listings that would be refused are left out and listed here."
            />
            <IntegrationTabs current="Feeds" />
            <FlashStatus />
            <p className="mb-4 text-sm">
                <a href="/agency/portals" className="underline">
                    Portals
                </a>{' '}
                ·{' '}
                <a href="/agency/api" className="underline">
                    Partners and API
                </a>
            </p>
            <SectionCard title="Add a feed">
                <FeedForm props={props} />
            </SectionCard>
            {props.feeds.map((f) => (
                <FeedCard key={f.id} feed={f} props={props} />
            ))}
        </BackOfficeShell>
    );
}
