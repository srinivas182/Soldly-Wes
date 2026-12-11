import PlatformLayout from '@/layouts/platform-layout';

interface DevelopersProps {
    baseUrl: string;
    scopes: Record<string, string>;
    events: string[];
    rate: number;
    developersUrl: string;
}

const code = 'bg-brand-cream mt-3 block overflow-x-auto rounded-xl p-4 text-xs leading-relaxed';

/** The partner guide for the Listings API and webhooks. The full contract is the OpenAPI file. */
export default function Developers({ baseUrl, scopes, events, rate, developersUrl }: DevelopersProps) {
    return (
        <PlatformLayout
            title="Listings API for partners"
            description="How partner websites and apps read SoldSolo listings with the Listings API and webhooks."
        >
            <article className="mx-auto max-w-3xl px-4 py-12 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">Listings API for partners</h1>
                <p className="mt-6 text-lg leading-relaxed">
                    The Listings API lets a partner’s website or app show an agency’s listings and keep them up to date. Each agency approves its own
                    partners, chooses what they can do, and can switch them off at any time.
                </p>
                <p className="bg-brand-cream mt-4 rounded-xl p-4 leading-relaxed">
                    Building an app for many agencies? Sign up on the{' '}
                    <a href={developersUrl} className="font-semibold underline">
                        developer portal
                    </a>{' '}
                    for sandbox keys, docs and a webhook tester. Agencies then connect your app in one click.
                </p>
                <p className="mt-3 leading-relaxed">
                    Partners see exactly what buyers see on the listing page. The API never returns seller details, and it never returns a street
                    address the seller chose to hide.
                </p>

                <h2 className="mt-10 text-2xl font-semibold">1. Get a token</h2>
                <p className="mt-3 leading-relaxed">
                    The agency gives you a client ID and secret from its Partners and API page. Swap them for a token that lasts one hour.
                </p>
                <pre className={code}>
                    {`curl -u CLIENT_ID:SECRET -d grant_type=client_credentials \\
  ${baseUrl}/oauth/token`}
                </pre>

                <h2 className="mt-10 text-2xl font-semibold">2. Read listings</h2>
                <pre className={code}>
                    {`GET ${baseUrl}/listings?status=active&limit=50
GET ${baseUrl}/listings?cursor=NEXT_CURSOR
GET ${baseUrl}/listings/{id}
Authorization: Bearer TOKEN`}
                </pre>
                <p className="mt-3 leading-relaxed">
                    A listing that has been withdrawn returns <code>410 Gone</code> with its status, so you can take it down.
                </p>

                <h2 className="mt-10 text-2xl font-semibold">3. Keep up with changes</h2>
                <p className="mt-3 leading-relaxed">
                    Ask for changes since your last cursor. If your cursor is more than 30 days old you get <code>410</code> and a fresh cursor: read
                    the listings again and carry on from there.
                </p>
                <pre className={code}>{`GET ${baseUrl}/changes?since=CURSOR`}</pre>
                <p className="mt-3">Events:</p>
                <ul className="mt-2 list-disc pl-6">
                    {events.map((e) => (
                        <li key={e}>
                            <code>{e}</code>
                        </li>
                    ))}
                </ul>

                <h2 className="mt-10 text-2xl font-semibold">4. Or let us tell you: webhooks</h2>
                <p className="mt-3 leading-relaxed">
                    The agency can add a webhook address for you on its Partners and API page. We send each event as a JSON POST, with headers{' '}
                    <code>Soldly-Event-Id</code>, <code>Soldly-Event-Type</code> and <code>Soldly-Signature: t=TIMESTAMP,v1=HMAC</code>.
                </p>
                <p className="mt-3 leading-relaxed">
                    Check the signature: compute HMAC-SHA256 of <code>TIMESTAMP.BODY</code> with your signing secret and compare it with{' '}
                    <code>v1</code>. Reject timestamps more than 5 minutes old, and ignore an event id you have already handled.
                </p>
                <pre className={code}>
                    {`{
  "id": "6f1c…",
  "type": "listing.published",
  "created_at": "2026-12-09T01:00:00+00:00",
  "data": { "listing": { "id": "01j…", "status": "active", … } }
}`}
                </pre>
                <p className="mt-3 leading-relaxed">
                    Answer with any 2xx within 10 seconds. If you don’t, we try again after 1, 5, 15, 60 minutes and then every few hours for 24
                    hours. After 3 days of failures we pause your webhook and tell the agency; once it is switched back on, you get what you missed.
                </p>

                <h2 className="mt-10 text-2xl font-semibold">What a partner can be allowed to do</h2>
                <dl className="mt-3 grid gap-2">
                    {Object.entries(scopes).map(([key, label]) => (
                        <div key={key}>
                            <dt className="font-mono text-sm">{key}</dt>
                            <dd className="text-brand-muted">{label}</dd>
                        </div>
                    ))}
                </dl>

                <h2 className="mt-10 text-2xl font-semibold">Limits and errors</h2>
                <ul className="mt-3 list-disc space-y-1 pl-6">
                    <li>{rate} calls a minute for each partner. Over that you get 429 and a Retry-After header.</li>
                    <li>401 means the token is missing, expired or the agency switched you off.</li>
                    <li>403 means the agency hasn’t allowed that action. The response says which one is needed.</li>
                </ul>
                <p className="mt-6">
                    <a href="/developers/openapi-v1.yaml" className="text-brand-green font-semibold underline">
                        Download the OpenAPI 3.1 description
                    </a>
                </p>
            </article>
        </PlatformLayout>
    );
}
