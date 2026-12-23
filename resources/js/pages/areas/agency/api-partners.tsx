import { router, useForm, usePage } from '@inertiajs/react';
import { Copy, KeyRound } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { IntegrationTabs } from '@/components/soldly/link-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface ApiCall {
    method: string;
    path: string;
    status: number;
    duration_ms: number;
    at: string;
}

export interface WebhookDeliveryRow {
    id: number;
    type: string;
    status: 'pending' | 'delivered' | 'failed' | 'gave_up';
    attempts: number;
    response_status: number | null;
    error: string | null;
    at: string;
}

export interface WebhookRow {
    id: number;
    url: string;
    events: string[];
    status: 'active' | 'paused' | 'off';
    failing_since: string | null;
    last_success_at: string | null;
    deliveries: WebhookDeliveryRow[];
}

export interface ApiPartner {
    id: number;
    name: string;
    client_id: string;
    scopes: string[];
    active: boolean;
    last_used_at: string | null;
    calls_this_month?: number;
    api_version?: 'v1' | 'v2';
    events_available?: string[];
    /** Apps connected through "Connect to SoldSolo" (Sprint 13.1). */
    app?: {
        developer: string;
        country: string;
        overseas: boolean;
        website: string | null;
        granted_at: string | null;
        scopes: { scope: string; label: string; personal: boolean }[];
    } | null;
    calls: ApiCall[];
    webhooks: WebhookRow[];
}

interface ApiPartnersProps {
    clients: ApiPartner[];
    scopes: Record<string, string>;
    events: string[];
    newWebhookSecret: { url: string; secret: string } | null;
    tokenUrl: string;
    docsUrl: string;
    newSecret: { client_id: string; secret: string; name: string } | null;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

function when(iso: string | null): string {
    return iso === null ? 'Never' : new Date(iso).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' });
}

/** Partners and API: approve partners, choose what each can do, see their calls, switch them off. */
export default function ApiPartners({ clients, scopes, events, newWebhookSecret, tokenUrl, docsUrl, newSecret }: ApiPartnersProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{ name: string; scopes: string[] }>({ name: '', scopes: ['listings:read', 'listings:changes'] });
    const [copied, setCopied] = useState(false);

    const create: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/agency/api', { preserveScroll: true, onSuccess: () => form.reset('name') });
    };
    const toggleScope = (key: string) =>
        form.setData('scopes', form.data.scopes.includes(key) ? form.data.scopes.filter((s) => s !== key) : [...form.data.scopes, key]);

    const copy = (text: string) => {
        void navigator.clipboard?.writeText(text);
        setCopied(true);
    };

    return (
        <BackOfficeShell area="agency" title="Partners and API">
            <PageHeader
                title="Partners and API"
                description="Let a partner’s website or app read your listings. You choose what each partner can do and can switch any of them off at once."
            />
            <IntegrationTabs current="Partners and API" />
            <p className="mb-4 text-sm">
                Need a file of listings on a schedule instead?{' '}
                <a href="/agency/feeds" className="underline">
                    Scheduled feeds
                </a>
            </p>

            {flash?.status && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl px-4 py-3 text-sm">
                    {flash.status}
                </p>
            )}

            {newSecret && (
                <div role="alert" className="border-brand-green mb-5 rounded-2xl border-2 bg-white p-5">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <KeyRound className="size-4" aria-hidden /> Secret for {newSecret.name}
                    </h2>
                    <p className="text-brand-muted mt-1 text-sm">Copy it now and give it to the partner. We won’t show it again.</p>
                    <dl className="mt-3 grid gap-2 text-sm">
                        <div>
                            <dt className="font-medium">Client ID</dt>
                            <dd>
                                <code className="bg-brand-cream rounded px-2 py-1 text-xs break-all">{newSecret.client_id}</code>
                            </dd>
                        </div>
                        <div>
                            <dt className="font-medium">Secret</dt>
                            <dd className="flex flex-wrap items-center gap-2">
                                <code className="bg-brand-cream rounded px-2 py-1 text-xs break-all">{newSecret.secret}</code>
                                <button type="button" className={ghost} onClick={() => copy(newSecret.secret)}>
                                    <Copy className="mr-1.5 size-4" aria-hidden /> {copied ? 'Copied' : 'Copy'}
                                </button>
                            </dd>
                        </div>
                    </dl>
                </div>
            )}

            {newWebhookSecret && (
                <div role="alert" className="border-brand-green mb-5 rounded-2xl border-2 bg-white p-5">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <KeyRound className="size-4" aria-hidden /> Signing secret for {newWebhookSecret.url}
                    </h2>
                    <p className="text-brand-muted mt-1 text-sm">
                        Give it to the partner so they can check each webhook really came from SoldSolo. We won’t show it again.
                    </p>
                    <p className="mt-3 flex flex-wrap items-center gap-2">
                        <code className="bg-brand-cream rounded px-2 py-1 text-xs break-all">{newWebhookSecret.secret}</code>
                        <button type="button" className={ghost} onClick={() => copy(newWebhookSecret.secret)}>
                            <Copy className="mr-1.5 size-4" aria-hidden /> {copied ? 'Copied' : 'Copy'}
                        </button>
                    </p>
                </div>
            )}

            <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <SectionCard title="Your partners">
                    {clients.length === 0 ? (
                        <p className="text-brand-muted text-sm">No partners yet. Add one when a website or app asks for access to your listings.</p>
                    ) : (
                        <ul className="divide-brand-line divide-y">
                            {clients.map((c) => (
                                <li key={c.id} className="py-4">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <p className="font-semibold">
                                                {c.name}{' '}
                                                <span
                                                    className={`ml-1 rounded-full px-2 py-0.5 text-xs font-medium ${c.active ? 'bg-tone-green-bg text-tone-green-fg' : 'bg-tone-gray-bg text-tone-gray-fg'}`}
                                                >
                                                    {c.active ? 'On' : 'Off'}
                                                </span>
                                            </p>
                                            {c.app ? (
                                                <p className="text-brand-muted text-sm">
                                                    App by {c.app.developer} ({c.app.country})
                                                    {c.app.granted_at ? `, connected ${c.app.granted_at}` : ''} · last call {when(c.last_used_at)} ·{' '}
                                                    {c.calls_this_month ?? 0} calls this month
                                                </p>
                                            ) : (
                                                <p className="text-brand-muted text-sm">
                                                    <code className="text-xs">{c.client_id}</code> · last call {when(c.last_used_at)} ·{' '}
                                                    {c.calls_this_month ?? 0} calls this month
                                                </p>
                                            )}
                                            {c.app?.overseas && (
                                                <p className="text-tone-amber-fg mt-1 text-sm">
                                                    This developer is outside Australia, so your listings' data goes overseas.
                                                </p>
                                            )}
                                            <p className="text-brand-muted mt-1 text-sm">
                                                {c.app
                                                    ? c.app.scopes.map((s) => s.label).join(' · ')
                                                    : c.scopes.map((s) => scopes[s] ?? s).join(' · ')}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                className={ghost}
                                                onClick={() => router.post(`/agency/api/${c.id}/toggle`, {}, { preserveScroll: true })}
                                            >
                                                {c.active ? 'Switch off' : 'Switch on'}
                                            </button>
                                            {!c.app && (
                                                <button
                                                    type="button"
                                                    className={ghost}
                                                    onClick={() => router.post(`/agency/api/${c.id}/secret`, {}, { preserveScroll: true })}
                                                >
                                                    New secret
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                className={ghost}
                                                onClick={() => {
                                                    if (window.confirm(`Remove ${c.name}? Its access stops straight away.`)) {
                                                        router.delete(`/agency/api/${c.id}`, { preserveScroll: true });
                                                    }
                                                }}
                                            >
                                                Remove
                                            </button>
                                        </div>
                                    </div>
                                    <Webhooks partner={c} events={c.events_available ?? events} />
                                    {c.calls.length > 0 && (
                                        <details className="mt-3">
                                            <summary className="cursor-pointer text-sm font-medium">Recent calls ({c.calls.length})</summary>
                                            <table className="mt-2 w-full text-left text-xs">
                                                <thead>
                                                    <tr className="text-brand-muted">
                                                        <th className="py-1 font-medium">When</th>
                                                        <th className="py-1 font-medium">Call</th>
                                                        <th className="py-1 font-medium">Result</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {c.calls.map((call, i) => (
                                                        <tr key={i} className="border-brand-line border-t">
                                                            <td className="py-1">{when(call.at)}</td>
                                                            <td className="py-1 break-all">
                                                                {call.method} {call.path}
                                                            </td>
                                                            <td className={`py-1 ${call.status >= 400 ? 'text-tone-red-fg' : ''}`}>
                                                                {call.status} · {call.duration_ms} ms
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </details>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <div className="grid content-start gap-5">
                    <SectionCard title="Add a partner">
                        <form onSubmit={create} className="grid gap-4">
                            <label className="text-sm font-medium">
                                Partner name
                                <input
                                    className={field}
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    maxLength={80}
                                    required
                                />
                                <InputError message={form.errors.name} />
                            </label>
                            <fieldset>
                                <legend className="text-sm font-medium">What the partner can do</legend>
                                <div className="mt-2 grid gap-2">
                                    {Object.entries(scopes).map(([key, label]) => (
                                        <label key={key} className="flex items-start gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                className="mt-0.5"
                                                checked={form.data.scopes.includes(key)}
                                                onChange={() => toggleScope(key)}
                                            />
                                            <span>{label}</span>
                                        </label>
                                    ))}
                                </div>
                                <InputError message={form.errors.scopes} />
                            </fieldset>
                            <div>
                                <button type="submit" disabled={form.processing} className={button}>
                                    Add partner
                                </button>
                            </div>
                        </form>
                    </SectionCard>
                    <SectionCard title="For the partner’s developers">
                        <p className="text-sm">
                            Partners swap the client ID and secret for a one-hour token at <code className="text-xs break-all">{tokenUrl}</code>.
                            Partners only see what buyers see: never seller details, and never a street address you hid.
                        </p>
                        <a href={docsUrl} className="text-brand-green mt-2 inline-block text-sm font-semibold underline">
                            Read the API guide
                        </a>
                    </SectionCard>
                </div>
            </div>
        </BackOfficeShell>
    );
}

const statusLabel: Record<WebhookRow['status'], string> = { active: 'On', paused: 'Paused after 3 days of failures', off: 'Off' };
const deliveryLabel: Record<WebhookDeliveryRow['status'], string> = {
    pending: 'Waiting',
    delivered: 'Delivered',
    failed: 'Retrying',
    gave_up: 'Gave up',
};

/** A partner's webhooks: add one, test it, switch it off, and see or resend recent deliveries. */
function Webhooks({ partner, events }: { partner: ApiPartner; events: string[] }) {
    const form = useForm<{ url: string; events: string[] }>({ url: '', events: [...events] });
    const [adding, setAdding] = useState(false);
    const allowed = partner.scopes.includes('webhooks');

    const add: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/agency/api/${partner.id}/webhooks`, { preserveScroll: true, onSuccess: () => setAdding(false) });
    };
    const toggleEvent = (key: string) =>
        form.setData('events', form.data.events.includes(key) ? form.data.events.filter((s) => s !== key) : [...form.data.events, key]);

    if (!allowed && partner.webhooks.length === 0) {
        return null;
    }

    return (
        <div className="mt-3">
            <h3 className="text-sm font-semibold">Webhooks</h3>
            {partner.webhooks.map((w) => (
                <div key={w.id} className="border-brand-line mt-2 rounded-xl border p-3 text-sm">
                    <p className="break-all">
                        <span className="font-medium">{w.url}</span>{' '}
                        <span
                            className={`ml-1 rounded-full px-2 py-0.5 text-xs font-medium ${w.status === 'active' ? 'bg-tone-green-bg text-tone-green-fg' : w.status === 'paused' ? 'bg-tone-red-bg text-tone-red-fg' : 'bg-tone-gray-bg text-tone-gray-fg'}`}
                        >
                            {statusLabel[w.status]}
                        </span>
                    </p>
                    <p className="text-brand-muted mt-1">
                        {w.events.join(' · ')}
                        {w.failing_since && ` · failing since ${when(w.failing_since)}`}
                    </p>
                    <div className="mt-2 flex flex-wrap gap-2">
                        <button
                            type="button"
                            className={ghost}
                            onClick={() => router.post(`/agency/webhooks/${w.id}/test`, {}, { preserveScroll: true })}
                        >
                            Send a test
                        </button>
                        <button
                            type="button"
                            className={ghost}
                            onClick={() => router.post(`/agency/webhooks/${w.id}/toggle`, {}, { preserveScroll: true })}
                        >
                            {w.status === 'active' ? 'Switch off' : 'Switch on'}
                        </button>
                        <button
                            type="button"
                            className={ghost}
                            onClick={() => {
                                if (window.confirm('Remove this webhook?')) {
                                    router.delete(`/agency/webhooks/${w.id}`, { preserveScroll: true });
                                }
                            }}
                        >
                            Remove
                        </button>
                    </div>
                    {w.deliveries.length > 0 && (
                        <details className="mt-2">
                            <summary className="cursor-pointer font-medium">Recent deliveries ({w.deliveries.length})</summary>
                            <ul className="mt-2 grid gap-1 text-xs">
                                {w.deliveries.map((d) => (
                                    <li key={d.id} className="flex flex-wrap items-center justify-between gap-2">
                                        <span>
                                            {when(d.at)} · {d.type} · {deliveryLabel[d.status]}
                                            {d.attempts > 1 && ` after ${d.attempts} tries`}
                                            {d.error && <span className="text-tone-red-fg"> · {d.error}</span>}
                                        </span>
                                        {d.status !== 'delivered' && d.status !== 'pending' && (
                                            <button
                                                type="button"
                                                className="text-brand-green font-semibold underline"
                                                onClick={() => router.post(`/agency/webhook-deliveries/${d.id}/replay`, {}, { preserveScroll: true })}
                                            >
                                                Send again
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}
                </div>
            ))}
            {allowed &&
                (adding ? (
                    <form onSubmit={add} className="border-brand-line mt-2 grid gap-3 rounded-xl border p-3">
                        <label className="text-sm font-medium">
                            Address that receives the webhooks
                            <input
                                className={field}
                                type="url"
                                placeholder="https://"
                                value={form.data.url}
                                onChange={(e) => form.setData('url', e.target.value)}
                                required
                            />
                            <InputError message={form.errors.url} />
                        </label>
                        <fieldset>
                            <legend className="text-sm font-medium">Events</legend>
                            <div className="mt-1 grid gap-1">
                                {events.map((e) => (
                                    <label key={e} className="flex items-center gap-2 text-sm">
                                        <input type="checkbox" checked={form.data.events.includes(e)} onChange={() => toggleEvent(e)} />
                                        {e}
                                    </label>
                                ))}
                            </div>
                            <InputError message={form.errors.events} />
                        </fieldset>
                        <div className="flex gap-2">
                            <button type="submit" disabled={form.processing} className={button}>
                                Add webhook
                            </button>
                            <button type="button" className={ghost} onClick={() => setAdding(false)}>
                                Cancel
                            </button>
                        </div>
                    </form>
                ) : (
                    <button type="button" className={`${ghost} mt-2`} onClick={() => setAdding(true)}>
                        Add a webhook
                    </button>
                ))}
        </div>
    );
}
