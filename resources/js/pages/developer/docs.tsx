import { Link } from '@inertiajs/react';
import { useState } from 'react';

import DeveloperLayout from '@/layouts/developer-layout';

type Operation = {
    id: string;
    method: string;
    path: string;
    summary: string;
    description: string;
    scopes: string[];
    parameters: { name: string; in: string; required: boolean; description: string }[];
    responses: string[];
};

export type DocsProps = {
    page: string;
    guides: Record<string, string>;
    versions: string[];
    reference: { title: string; description: string; server: string; operations: Operation[] } | null;
    apps: { id: number; name: string }[];
    urls: { token: string; authorize: string; api: string };
    scopes: { scope: string; label: string; personal: boolean }[];
    events: string[];
};

const code = 'bg-brand-cream mt-3 block overflow-x-auto rounded-xl p-4 text-xs leading-relaxed';
const h2 = 'mt-8 text-xl font-semibold';

function TryIt({ op, server, apps }: { op: Operation; server: string; apps: DocsProps['apps'] }) {
    const [app, setApp] = useState(apps[0]?.id);
    const [path, setPath] = useState(new URL(server).pathname + op.path.replace('{id}', ''));
    const [result, setResult] = useState<string | null>(null);
    if (op.method !== 'GET' || apps.length === 0) {
        return null;
    }
    const token = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

    return (
        <div className="mt-3 rounded-xl border p-3">
            <p className="text-sm font-medium">Try it against your sandbox</p>
            <div className="mt-2 flex flex-wrap items-end gap-2">
                {apps.length > 1 && (
                    <label className="text-sm">
                        App
                        <select
                            className="border-brand-line ml-1 rounded border px-2 py-1"
                            value={app}
                            onChange={(e) => setApp(Number(e.target.value))}
                        >
                            {apps.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.name}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                <label className="grow text-sm">
                    <span className="sr-only">Path</span>
                    <input
                        className="border-brand-line w-full rounded border px-2 py-1 font-mono text-xs"
                        value={path}
                        onChange={(e) => setPath(e.target.value)}
                    />
                </label>
                <button
                    type="button"
                    className="bg-brand-ink min-h-11 rounded-full px-4 text-sm font-semibold text-white"
                    onClick={() => {
                        setResult('Calling…');
                        void fetch(`/apps/${app}/try`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                            body: JSON.stringify({ path }),
                        })
                            .then((r) => r.json())
                            .then((j) => setResult(JSON.stringify(j, null, 2)))
                            .catch(() => setResult('That didn’t work. Check the path and try again.'));
                    }}
                >
                    Send
                </button>
            </div>
            {result && (
                <pre role="status" className={code}>
                    {result}
                </pre>
            )}
        </div>
    );
}

function Reference({ reference, apps }: { reference: NonNullable<DocsProps['reference']>; apps: DocsProps['apps'] }) {
    return (
        <>
            <h1 className="text-3xl font-bold">{reference.title}</h1>
            <p className="mt-3 whitespace-pre-line">{reference.description}</p>
            <p className="text-brand-muted mt-2 text-sm">
                Base address <code>{reference.server}</code>
            </p>
            {reference.operations.map((op) => (
                <section key={op.id} id={op.id} className="border-brand-line mt-6 rounded-2xl border p-4">
                    <h2 className="font-semibold">
                        <code className="bg-brand-ink mr-2 rounded px-2 py-0.5 text-xs text-white">{op.method}</code>
                        <code>{op.path}</code>
                    </h2>
                    <p className="mt-1">{op.summary}</p>
                    {op.description && <p className="text-brand-muted mt-1 text-sm whitespace-pre-line">{op.description}</p>}
                    {op.scopes.length > 0 && <p className="mt-1 text-sm">Needs: {op.scopes.join(', ')}</p>}
                    {op.parameters.length > 0 && (
                        <table className="mt-2 w-full text-left text-sm">
                            <caption className="sr-only">Parameters</caption>
                            <thead>
                                <tr className="text-brand-muted">
                                    <th scope="col" className="font-medium">
                                        Parameter
                                    </th>
                                    <th scope="col" className="font-medium">
                                        In
                                    </th>
                                    <th scope="col" className="font-medium">
                                        About
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {op.parameters.map((p) => (
                                    <tr key={p.in + p.name}>
                                        <td>
                                            <code>{p.name}</code>
                                            {p.required && ' (required)'}
                                        </td>
                                        <td>{p.in}</td>
                                        <td>{p.description}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                    <p className="text-brand-muted mt-1 text-xs">Answers: {op.responses.join(', ')}</p>
                    <TryIt op={op} server={reference.server} apps={apps} />
                </section>
            ))}
        </>
    );
}

function Guide({ page, urls, scopes, events }: DocsProps) {
    switch (page) {
        case 'authorisation':
            return (
                <>
                    <h1 className="text-3xl font-bold">Connect to SoldSolo (OAuth 2.0)</h1>
                    <p className="mt-3">
                        Each agency approves your app itself. You get a token for that agency only, and the agency can switch you off at any time.
                    </p>
                    <h2 className={h2}>1. Send the principal to SoldSolo</h2>
                    <p className="mt-2">Make a PKCE code verifier, keep it, and send its S256 challenge:</p>
                    <pre className={code}>{`${urls.authorize}?response_type=code&client_id=LIVE_CLIENT_ID
  &redirect_uri=https://yourapp.com.au/callback&scope=listings:read%20webhooks
  &state=RANDOM&code_challenge=BASE64URL(SHA256(verifier))&code_challenge_method=S256`}</pre>
                    <p className="mt-2">
                        They see your business, your country and what you ask for in plain words, then approve. SoldSolo sends them back with{' '}
                        <code>?code=…&state=…</code>.
                    </p>
                    <h2 className={h2}>2. Swap the code for tokens</h2>
                    <pre className={code}>{`curl -u LIVE_CLIENT_ID:SECRET ${urls.token} \\
  -d grant_type=authorization_code -d code=CODE \\
  -d redirect_uri=https://yourapp.com.au/callback -d code_verifier=VERIFIER`}</pre>
                    <p className="mt-2">
                        Access tokens last an hour. Refresh tokens last 30 days and change every time you use one; using an old one ends every token
                        for that agency.
                    </p>
                    <pre className={code}>{`curl -u LIVE_CLIENT_ID:SECRET ${urls.token} -d grant_type=refresh_token -d refresh_token=REFRESH`}</pre>
                    <h2 className={h2}>What agencies can allow</h2>
                    <ul className="mt-2 list-disc pl-5 text-sm">
                        {scopes.map((s) => (
                            <li key={s.scope}>
                                <code>{s.scope}</code>: {s.label}
                                {s.personal && ' (personal information: reviewed by SoldSolo first)'}
                            </li>
                        ))}
                    </ul>
                </>
            );
        case 'sandbox':
            return (
                <>
                    <h1 className="text-3xl font-bold">The sandbox</h1>
                    <p className="mt-3">
                        Every app has its own sandbox agency with about 40 made-up listings in every category and status, plus contacts, enquiries,
                        inspections, bookings and sold results.
                    </p>
                    <p className="mt-2">Use your sandbox client with client credentials:</p>
                    <pre className={code}>{`curl -u SANDBOX_CLIENT_ID:SECRET -d grant_type=client_credentials ${urls.token}`}</pre>
                    <p className="mt-2">
                        On your app's Sandbox tab you can make a listing go live, change price, go under offer, sell or be withdrawn. Each sends real
                        signed webhooks. Reset puts the sample data back.
                    </p>
                    <p className="mt-2">Sandbox data never appears on SoldSolo's sites, the portals, buyer alerts or reports.</p>
                </>
            );
        case 'webhooks':
            return (
                <>
                    <h1 className="text-3xl font-bold">Webhooks</h1>
                    <p className="mt-3">
                        Set one address for your app; every agency that connects you sends its events there, signed with your app's secret.
                    </p>
                    <h2 className={h2}>Events</h2>
                    <ul className="mt-2 list-disc pl-5 text-sm">
                        {events.map((e) => (
                            <li key={e}>
                                <code>{e}</code>
                            </li>
                        ))}
                    </ul>
                    <h2 className={h2}>Check the signature</h2>
                    <p className="mt-2">
                        The <code>Soldly-Signature</code> header is <code>t=TIMESTAMP,v1=SIGNATURE</code>. Work out HMAC-SHA256 of{' '}
                        <code>TIMESTAMP.BODY</code> with your secret and compare in constant time. Reject timestamps more than five minutes old.
                    </p>
                    <pre className={code}>{`// PHP
[$t, $v1] = sscanf($header, 't=%d,v1=%s');
$ok = abs(time() - $t) < 300 && hash_equals(hash_hmac('sha256', $t.'.'.$body, $secret), $v1);

// JavaScript (Node)
const [t, v1] = header.match(/t=(\\d+),v1=(\\w+)/).slice(1);
const ok = Math.abs(Date.now() / 1000 - t) < 300 &&
  crypto.timingSafeEqual(Buffer.from(v1), Buffer.from(crypto.createHmac('sha256', secret).update(t + '.' + body).digest('hex')));`}</pre>
                    <p className="mt-2">
                        Answer with any 2xx within 10 seconds. Anything else is retried with growing gaps for 24 hours. Use{' '}
                        <code>Soldly-Event-Id</code> to ignore repeats.
                    </p>
                </>
            );
        case 'errors':
            return (
                <>
                    <h1 className="text-3xl font-bold">Errors and limits</h1>
                    <ul className="mt-3 list-disc pl-5">
                        <li>
                            <code>401 invalid_token</code>: the token is missing, wrong or more than an hour old. Get a new one.
                        </li>
                        <li>
                            <code>403 insufficient_scope</code>: the agency hasn't allowed this. The message says which scope is needed.
                        </li>
                        <li>
                            <code>404</code>: not found, or not one of this agency's listings.
                        </li>
                        <li>
                            <code>410 cursor_expired</code>: change-feed cursors last 30 days. Read the listings again, then follow the feed.
                        </li>
                        <li>
                            <code>429 rate_limited</code>: wait for the seconds in <code>Retry-After</code>.
                        </li>
                    </ul>
                </>
            );
        case 'changelog':
            return (
                <>
                    <h1 className="text-3xl font-bold">Changelog</h1>
                    <h2 className={h2}>January 2027</h2>
                    <ul className="mt-2 list-disc pl-5">
                        <li>
                            Listings API v2: sold results, enquiries (read and send), inspections and bookings, agents and offices, contact consent
                            and one change feed for every resource. ETags, ?fields=, Idempotency-Key on creates and RFC 9457 problem details. Webhooks
                            gain enquiry, inspection, booking, price-change and agent events.
                        </li>
                        <li>Rate limits by the agency's plan: Starter 60, Pro 300, Network 1,000 calls a minute.</li>
                        <li>v1 keeps working unchanged until 31 January 2028. v1 answers carry Deprecation and Sunset headers.</li>
                        <li>
                            POST /webhooks lets a client register its own webhook address, and GET /site gives each listing's main address (for
                            website plugins).
                        </li>
                        <li>Scheduled feeds (REAXML, Juwai XML, JSON), the website widget and the WordPress plugin for agencies.</li>
                        <li>
                            The developer portal: self-serve sign-up, apps with sandbox and live keys, the sandbox and its event simulator, the
                            webhook tester and inbox.
                        </li>
                        <li>"Connect to SoldSolo": the OAuth 2.0 authorisation code flow with PKCE and refresh tokens.</li>
                    </ul>
                    <h2 className={h2}>December 2026</h2>
                    <ul className="mt-2 list-disc pl-5">
                        <li>Listings API v1 and signed webhooks.</li>
                    </ul>
                </>
            );
        default:
            return (
                <>
                    <h1 className="text-3xl font-bold">Getting started</h1>
                    <ol className="mt-4 list-decimal space-y-2 pl-5">
                        <li>
                            <Link href="/signup" className="underline">
                                Sign up
                            </Link>{' '}
                            and turn on two-factor authentication.
                        </li>
                        <li>Make an app. You get sandbox keys and live keys; copy the secrets when they are shown.</li>
                        <li>Get a sandbox token and read the sample listings:</li>
                    </ol>
                    <pre className={code}>{`curl -u SANDBOX_CLIENT_ID:SECRET -d grant_type=client_credentials ${urls.token}
curl -H "Authorization: Bearer TOKEN" ${urls.api}/v2/listings`}</pre>
                    <ol start={4} className="mt-4 list-decimal space-y-2 pl-5">
                        <li>Set a webhook address (or use your test inbox) and make events happen in the sandbox.</li>
                        <li>Add your redirect address and send agencies your Connect to SoldSolo link.</li>
                    </ol>
                </>
            );
    }
}

/** Developer docs and the API reference (Sprint 13.1). */
export default function DeveloperDocs(props: DocsProps) {
    return (
        <DeveloperLayout title="Docs" wide>
            <div className="grid gap-8 md:grid-cols-[14rem_1fr]">
                <nav aria-label="Docs" className="text-sm">
                    <ul className="space-y-1">
                        {Object.entries(props.guides).map(([k, v]) => (
                            <li key={k}>
                                <Link
                                    href={`/docs/${k}`}
                                    aria-current={props.page === k ? 'page' : undefined}
                                    className={props.page === k ? 'font-semibold' : 'underline'}
                                >
                                    {v}
                                </Link>
                            </li>
                        ))}
                        {props.versions.map((v) => (
                            <li key={v}>
                                <Link
                                    href={`/docs/reference-${v}`}
                                    aria-current={props.page === `reference-${v}` ? 'page' : undefined}
                                    className={props.page === `reference-${v}` ? 'font-semibold' : 'underline'}
                                >
                                    API reference {v}
                                </Link>
                                {' · '}
                                <a href={`/developers/openapi-${v}.yaml`} className="underline">
                                    OpenAPI
                                </a>
                            </li>
                        ))}
                    </ul>
                </nav>
                <article>{props.reference ? <Reference reference={props.reference} apps={props.apps} /> : <Guide {...props} />}</article>
            </div>
        </DeveloperLayout>
    );
}
