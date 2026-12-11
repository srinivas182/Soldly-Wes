import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import DeveloperLayout from '@/layouts/developer-layout';

import { field, reviewLabels, type Scope, ScopePicker } from './apps';

type InboxRequest = { id: number; method: string; headers: Record<string, string>; body: string; at: string };
type TestResult = {
    url: string;
    headers: Record<string, string>;
    body: string;
    status: number | null;
    response: string | null;
    ms: number;
    error: string | null;
};

export type DeveloperAppProps = {
    app: {
        id: number;
        name: string;
        description: string;
        website: string | null;
        scopes: string[];
        redirect_uris: string[];
        review_status: string;
        review_note: string | null;
        needs_review: boolean;
        suspended_reason: string | null;
        webhook_url: string | null;
        webhook_events: string[];
    };
    clients: { environment: 'sandbox' | 'live'; client_id: string; last_used_at: string | null; previous_until: string | null }[];
    secrets: Partial<Record<'sandbox' | 'live', string>> | null;
    webhookSecret: string | null;
    testResult: TestResult | null;
    urls: { token: string; authorize: string; api: string; inbox: string };
    connectLink: string | null;
    scopes: Scope[];
    events: string[];
    simulate: Record<string, string>;
    usage: { day: string; calls: number; errors: number; ms: number }[];
    agencies: { name: string; scopes: string[]; active: boolean; granted_at: string | null; last_used_at: string | null }[];
    sandbox: { agency: string; reset_at: string } | null;
    inbox: InboxRequest[];
};

const solid = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50';
const ghost = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium';
const code = 'bg-brand-cream block overflow-x-auto rounded-xl p-3 text-xs leading-relaxed';
const tabs = ['Keys', 'Settings', 'Sandbox', 'Webhooks', 'Usage'] as const;

function Section({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <section className="border-brand-line mt-6 rounded-2xl border p-5">
            <h2 className="text-lg font-semibold">{title}</h2>
            <div className="mt-3">{children}</div>
        </section>
    );
}

function Keys({ clients, secrets, urls, app, connectLink }: Pick<DeveloperAppProps, 'clients' | 'secrets' | 'urls' | 'app' | 'connectLink'>) {
    return (
        <>
            {secrets && (
                <div role="alert" className="bg-tone-amber-bg text-tone-amber-fg mt-6 rounded-2xl p-4 text-sm">
                    <p className="font-semibold">Copy your secret now. It won't be shown again.</p>
                    {Object.entries(secrets).map(([env, s]) => (
                        <p key={env} className="mt-2 break-all">
                            {env === 'sandbox' ? 'Sandbox' : 'Live'}: <code>{s}</code>
                        </p>
                    ))}
                </div>
            )}
            {clients.map((c) => (
                <Section key={c.environment} title={c.environment === 'sandbox' ? 'Sandbox keys' : 'Live keys'}>
                    <p className="text-sm">
                        Client ID <code className="text-xs">{c.client_id}</code>
                    </p>
                    <p className="text-brand-muted text-sm">
                        Last used {c.last_used_at ? new Date(c.last_used_at).toLocaleString() : 'never'}
                        {c.previous_until && ` · the old secret works until ${new Date(c.previous_until).toLocaleString()}`}
                    </p>
                    <button
                        type="button"
                        className={`${ghost} mt-3`}
                        onClick={() => router.post(`/apps/${app.id}/clients/${c.environment}/roll`, {}, { preserveScroll: true })}
                    >
                        Make a new secret
                    </button>
                    {c.environment === 'sandbox' ? (
                        <pre
                            className={`${code} mt-3`}
                        >{`curl -u ${c.client_id}:SECRET -d grant_type=client_credentials ${urls.token}\ncurl -H "Authorization: Bearer TOKEN" ${urls.api}/listings`}</pre>
                    ) : (
                        <p className="mt-3 text-sm">
                            Live tokens come from each agency that approves your app, through the authorisation code flow below.
                        </p>
                    )}
                </Section>
            ))}
            <Section title="Connect to SoldSolo link">
                {app.suspended_reason ? (
                    <p className="text-tone-red-fg text-sm">SoldSolo suspended this app: {app.suspended_reason}</p>
                ) : app.needs_review && app.review_status !== 'approved' ? (
                    <p className="text-sm">
                        {reviewLabels[app.review_status]}. Your app asks for personal information, so SoldSolo checks it before agencies can connect
                        it (usually within two business days).
                        {app.review_note && <span className="block">SoldSolo's note: {app.review_note}</span>}
                    </p>
                ) : connectLink ? (
                    <>
                        <p className="text-sm">
                            Send agencies to this address (fill in your own state and PKCE code challenge). A principal approves in one screen.
                        </p>
                        <pre className={`${code} mt-2`}>{connectLink}</pre>
                    </>
                ) : (
                    <p className="text-sm">Add a redirect address under Settings to get your link.</p>
                )}
            </Section>
        </>
    );
}

function Settings({ app, scopes }: Pick<DeveloperAppProps, 'app' | 'scopes'>) {
    const form = useForm({
        name: app.name,
        description: app.description,
        website: app.website ?? '',
        scopes: app.scopes,
        redirect_uris: [...app.redirect_uris, ''].slice(0, 5),
    });
    const errors = form.errors as Record<string, string>;

    return (
        <Section title="Settings">
            <form
                className="max-w-2xl space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({ ...d, redirect_uris: d.redirect_uris.filter((u) => u.trim() !== '') }));
                    form.put(`/apps/${app.id}`, { preserveScroll: true });
                }}
            >
                <label className="block text-sm font-medium">
                    Name
                    <input className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <InputError message={errors.name} />
                </label>
                <label className="block text-sm font-medium">
                    Description
                    <textarea
                        className={field}
                        rows={3}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                    <InputError message={errors.description} />
                </label>
                <label className="block text-sm font-medium">
                    Website
                    <input className={field} value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} />
                    <InputError message={errors.website} />
                </label>
                <ScopePicker scopes={scopes} value={form.data.scopes} onChange={(v) => form.setData('scopes', v)} />
                <fieldset className="text-sm">
                    <legend className="font-medium">Redirect addresses</legend>
                    {form.data.redirect_uris.map((u, i) => (
                        <label key={i} className="mt-1 block">
                            <span className="sr-only">Redirect address {i + 1}</span>
                            <input
                                className={field}
                                value={u}
                                onChange={(e) =>
                                    form.setData(
                                        'redirect_uris',
                                        form.data.redirect_uris.map((x, n) => (n === i ? e.target.value : x)),
                                    )
                                }
                            />
                            <InputError message={errors[`redirect_uris.${i}`]} />
                        </label>
                    ))}
                </fieldset>
                <button type="submit" className={solid} disabled={form.processing}>
                    Save
                </button>
            </form>
        </Section>
    );
}

function Sandbox({ app, sandbox, simulate, urls }: Pick<DeveloperAppProps, 'app' | 'sandbox' | 'simulate' | 'urls'>) {
    const [event, setEvent] = useState(Object.keys(simulate)[0]);

    return (
        <Section title="Sandbox">
            <p className="text-sm">
                {sandbox
                    ? `${sandbox.agency}, last reset ${new Date(sandbox.reset_at).toLocaleString()}.`
                    : 'Your sandbox is made the first time you ask for a sandbox token.'}{' '}
                About 40 made-up listings with contacts, enquiries, inspections and sold results. Nothing here is real or shown anywhere else.
            </p>
            <div className="mt-4 flex flex-wrap items-end gap-3">
                <label className="block text-sm font-medium">
                    Make something happen
                    <select className={field} value={event} onChange={(e) => setEvent(e.target.value)}>
                        {Object.entries(simulate).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <button
                    type="button"
                    className={solid}
                    onClick={() => router.post(`/apps/${app.id}/sandbox/simulate`, { event }, { preserveScroll: true })}
                >
                    Do it
                </button>
                <button
                    type="button"
                    className={ghost}
                    onClick={() => {
                        if (window.confirm('Reset the sandbox? Everything you changed or added there is removed.')) {
                            router.post(`/apps/${app.id}/sandbox/reset`, {}, { preserveScroll: true });
                        }
                    }}
                >
                    Reset sandbox
                </button>
            </div>
            <p className="text-brand-muted mt-3 text-xs">
                To test the approval screen, open your sandbox connect link while signed in here: {urls.authorize}
            </p>
        </Section>
    );
}

function Webhooks({
    app,
    events,
    webhookSecret,
    urls,
    inbox,
    testResult: result,
}: Pick<DeveloperAppProps, 'app' | 'events' | 'webhookSecret' | 'urls' | 'inbox' | 'testResult'>) {
    const form = useForm({ webhook_url: app.webhook_url ?? '', webhook_events: app.webhook_events.length > 0 ? app.webhook_events : events });
    const test = useForm({ url: app.webhook_url ?? urls.inbox, event: events[0] ?? 'ping' });
    const [requests, setRequests] = useState(inbox);
    useEffect(() => {
        const id = window.setInterval(() => {
            void fetch(`/apps/${app.id}/inbox`, { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : null))
                .then((j: { requests: InboxRequest[] } | null) => j && setRequests(j.requests));
        }, 5000);
        return () => window.clearInterval(id);
    }, [app.id]);

    return (
        <>
            <Section title="Where webhooks go">
                <form
                    className="max-w-2xl space-y-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(`/apps/${app.id}/webhook`, { preserveScroll: true });
                    }}
                >
                    <label className="block text-sm font-medium">
                        Address (https)
                        <input
                            className={field}
                            value={form.data.webhook_url}
                            onChange={(e) => form.setData('webhook_url', e.target.value)}
                            placeholder={urls.inbox}
                        />
                        <span className="text-brand-muted block text-xs font-normal">No server yet? Use your test inbox: {urls.inbox}</span>
                        <InputError message={form.errors.webhook_url} />
                    </label>
                    <fieldset className="text-sm">
                        <legend className="font-medium">Events</legend>
                        {events.map((ev) => (
                            <label key={ev} className="mt-1 flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={form.data.webhook_events.includes(ev)}
                                    onChange={(e) =>
                                        form.setData(
                                            'webhook_events',
                                            e.target.checked ? [...form.data.webhook_events, ev] : form.data.webhook_events.filter((x) => x !== ev),
                                        )
                                    }
                                />
                                <code className="text-xs">{ev}</code>
                            </label>
                        ))}
                    </fieldset>
                    <button type="submit" className={solid} disabled={form.processing}>
                        Save
                    </button>
                </form>
                <div className="mt-4 flex flex-wrap gap-2">
                    <button
                        type="button"
                        className={ghost}
                        onClick={() => router.post(`/apps/${app.id}/webhook/reveal`, {}, { preserveScroll: true })}
                    >
                        Show signing secret
                    </button>
                    <button type="button" className={ghost} onClick={() => router.post(`/apps/${app.id}/webhook/roll`, {}, { preserveScroll: true })}>
                        Make a new signing secret
                    </button>
                </div>
                {webhookSecret && (
                    <p className="mt-2 text-sm break-all">
                        Signing secret: <code>{webhookSecret}</code>
                    </p>
                )}
                <p className="text-brand-muted mt-3 text-xs">
                    Check each delivery: the Soldly-Signature header is t=TIMESTAMP,v1=HMAC-SHA256(secret, "TIMESTAMP.BODY"). Reject anything older
                    than five minutes.
                </p>
            </Section>
            <Section title="Send a test event">
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        test.post(`/apps/${app.id}/tester`, { preserveScroll: true });
                    }}
                >
                    <label className="block grow text-sm font-medium">
                        Address
                        <input className={field} value={test.data.url} onChange={(e) => test.setData('url', e.target.value)} />
                    </label>
                    <label className="block text-sm font-medium">
                        Event
                        <select className={field} value={test.data.event} onChange={(e) => test.setData('event', e.target.value)}>
                            {[...events, 'ping'].map((ev) => (
                                <option key={ev} value={ev}>
                                    {ev}
                                </option>
                            ))}
                        </select>
                    </label>
                    <button type="submit" className={solid} disabled={test.processing}>
                        Send
                    </button>
                </form>
                {result && (
                    <div role="status" className="mt-4 text-sm">
                        <p className={result.error ? 'text-tone-red-fg' : 'text-tone-green-fg'}>
                            {result.error ?? `Delivered: ${result.status} in ${result.ms} ms.`}
                        </p>
                        <details className="mt-2">
                            <summary className="cursor-pointer">What SoldSolo sent</summary>
                            <pre className={`${code} mt-2`}>
                                {Object.entries(result.headers)
                                    .map(([k, v]) => `${k}: ${v}`)
                                    .join('\n')}
                            </pre>
                            <pre className={`${code} mt-2`}>{result.body}</pre>
                            {result.response && <pre className={`${code} mt-2`}>{result.response}</pre>}
                        </details>
                    </div>
                )}
            </Section>
            <Section title="Test inbox">
                <p className="text-brand-muted text-sm">Deliveries to {urls.inbox} from the last day. Updates every few seconds.</p>
                {requests.length === 0 ? (
                    <p className="mt-2 text-sm">Nothing yet.</p>
                ) : (
                    <ul className="mt-2 space-y-2">
                        {requests.map((r) => (
                            <li key={r.id}>
                                <details>
                                    <summary className="cursor-pointer text-sm">
                                        {r.headers['soldly-event-type'] ?? r.method} · {new Date(r.at).toLocaleTimeString()}
                                    </summary>
                                    <pre className={`${code} mt-1`}>
                                        {Object.entries(r.headers)
                                            .map(([k, v]) => `${k}: ${v}`)
                                            .join('\n')}
                                    </pre>
                                    <pre className={`${code} mt-1`}>{r.body}</pre>
                                </details>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
        </>
    );
}

function Usage({ usage, agencies }: Pick<DeveloperAppProps, 'usage' | 'agencies'>) {
    const max = Math.max(1, ...usage.map((u) => u.calls));

    return (
        <>
            <Section title="Calls in the last 30 days">
                {usage.length === 0 ? (
                    <p className="text-sm">No calls yet.</p>
                ) : (
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">Calls, errors and average time each day</caption>
                        <thead>
                            <tr className="text-brand-muted">
                                <th scope="col" className="py-1 font-medium">
                                    Day
                                </th>
                                <th scope="col" className="py-1 font-medium">
                                    Calls
                                </th>
                                <th scope="col" className="py-1 font-medium">
                                    Errors
                                </th>
                                <th scope="col" className="py-1 font-medium">
                                    Average
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {usage.map((u) => (
                                <tr key={u.day}>
                                    <td className="py-1">{u.day}</td>
                                    <td className="py-1">
                                        <span
                                            className="bg-brand-green mr-2 inline-block h-2 rounded align-middle"
                                            style={{ width: `${Math.round((u.calls / max) * 120)}px` }}
                                            aria-hidden
                                        />
                                        {u.calls}
                                    </td>
                                    <td className="py-1">{u.errors}</td>
                                    <td className="py-1">{u.ms} ms</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>
            <Section title="Agencies connected">
                {agencies.length === 0 ? (
                    <p className="text-sm">None yet.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {agencies.map((a, i) => (
                            <li key={i} className="py-2">
                                <span className="font-medium">{a.name}</span> · {a.active ? 'On' : 'Switched off by the agency'} · connected{' '}
                                {a.granted_at}
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
        </>
    );
}

/** One app on the developer portal (Sprint 13.1). */
export default function DeveloperAppPage(props: DeveloperAppProps) {
    const [tab, setTab] = useState<(typeof tabs)[number]>(props.testResult || props.webhookSecret ? 'Webhooks' : 'Keys');

    return (
        <DeveloperLayout title={props.app.name}>
            <a href="/apps" className="text-sm underline">
                My apps
            </a>
            <h1 className="mt-2 text-3xl font-bold">{props.app.name}</h1>
            <div role="tablist" aria-label="App sections" className="mt-4 flex flex-wrap gap-1">
                {tabs.map((t) => (
                    <button
                        key={t}
                        type="button"
                        role="tab"
                        aria-selected={tab === t}
                        className={`min-h-11 rounded-full px-4 text-sm font-medium ${tab === t ? 'bg-brand-ink text-white' : 'border-brand-line border'}`}
                        onClick={() => setTab(t)}
                    >
                        {t}
                    </button>
                ))}
            </div>
            <div role="tabpanel" aria-label={tab}>
                {tab === 'Keys' && <Keys {...props} />}
                {tab === 'Settings' && <Settings {...props} />}
                {tab === 'Sandbox' && <Sandbox {...props} />}
                {tab === 'Webhooks' && <Webhooks {...props} />}
                {tab === 'Usage' && <Usage {...props} />}
            </div>
        </DeveloperLayout>
    );
}
