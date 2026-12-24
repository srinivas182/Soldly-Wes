import { router } from '@inertiajs/react';
import { useState } from 'react';

import { SimplePage } from '@/components/soldly/simple-page';

export type AuthorizeProps = {
    problem: string | null;
    sandbox?: boolean;
    app?: { name: string; description: string; website: string | null };
    developer?: { name: string; country: string; overseas: boolean; abn: string | null; privacy_email: string | null } | null;
    scopes?: { scope: string; label: string; personal: boolean }[];
    agencies?: { id: number; name: string }[];
    /** Sprint 63.1: an agent connects only the listings they lead (socialrealestate.ai). */
    forAgent?: boolean;
    query?: Record<string, string>;
    termsUrl?: string;
};

/** "Connect to SoldSolo" (Sprint 13.1): a principal approves an app for their agency. */
export default function Authorize({
    problem,
    sandbox,
    app,
    developer,
    scopes = [],
    agencies = [],
    forAgent = false,
    query = {},
    termsUrl,
}: AuthorizeProps) {
    const [chosen, setChosen] = useState(scopes.map((s) => s.scope));
    const [agency, setAgency] = useState(agencies[0]?.id ?? null);
    const [busy, setBusy] = useState(false);
    if (problem || !app) {
        return (
            <SimplePage title="Can't connect this app">
                <h1 className="text-2xl font-bold">This app can't be connected</h1>
                <p className="mt-2">{problem}</p>
            </SimplePage>
        );
    }
    const decide = (approve: boolean) => {
        setBusy(true);
        router.post('/oauth/authorize', { approve, query, scopes: chosen, agency_id: agency }, { onFinish: () => setBusy(false) });
    };

    return (
        <SimplePage title={`Connect ${app.name}`}>
            <h1 className="text-2xl font-bold">
                Connect {app.name} to {sandbox ? 'your sandbox' : 'SoldSolo'}?
            </h1>
            <p className="mt-2">{app.description}</p>
            {developer && (
                <p className="text-brand-muted mt-2 text-sm">
                    Made by {developer.name}
                    {developer.abn && ` (ABN ${developer.abn})`}, based in {developer.country}
                    {app.website && (
                        <>
                            {' · '}
                            <a href={app.website} className="underline" target="_blank" rel="noreferrer">
                                website<span className="sr-only"> (opens in a new tab)</span>
                            </a>
                        </>
                    )}
                </p>
            )}
            {developer?.overseas && (
                <p className="bg-tone-amber-bg text-tone-amber-fg mt-3 rounded-xl p-3 text-sm">
                    This developer is outside Australia. Approving sends the information below overseas, so tell your clients if your privacy policy
                    needs it.
                </p>
            )}
            <fieldset className="mt-4">
                <legend className="font-semibold">It will be able to</legend>
                {scopes.map((s) => (
                    <label key={s.scope} className="mt-2 flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="mt-1 size-4"
                            checked={chosen.includes(s.scope)}
                            onChange={(e) => setChosen(e.target.checked ? [...chosen, s.scope] : chosen.filter((x) => x !== s.scope))}
                        />
                        <span>
                            {s.label}
                            {s.personal && <span className="text-tone-amber-fg block text-xs">Includes buyers' or contacts' personal details.</span>}
                        </span>
                    </label>
                ))}
            </fieldset>
            {agencies.length > 1 && (
                <label className="mt-4 block text-sm font-medium">
                    For
                    <select
                        className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2"
                        value={agency ?? ''}
                        onChange={(e) => setAgency(Number(e.target.value))}
                    >
                        {agencies.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            {agencies.length === 1 && (
                <p className="mt-4 text-sm">{forAgent ? `For the listings you lead at ${agencies[0].name}.` : `For ${agencies[0].name}.`}</p>
            )}
            {forAgent && agencies.length > 1 && <p className="mt-2 text-sm">Only the listings you lead are shared.</p>}
            <p className="text-brand-muted mt-4 text-sm">
                The developer agreed to SoldSolo's{' '}
                <a href={termsUrl} className="underline" target="_blank" rel="noreferrer">
                    partner terms<span className="sr-only"> (opens in a new tab)</span>
                </a>
                . You can switch the app off at any time on your Partners and API page.
            </p>
            <div className="mt-5 flex flex-wrap gap-3">
                <button
                    type="button"
                    className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white disabled:opacity-50"
                    disabled={busy || chosen.length === 0}
                    onClick={() => decide(true)}
                >
                    Approve
                </button>
                <button
                    type="button"
                    className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-5 font-semibold"
                    disabled={busy}
                    onClick={() => decide(false)}
                >
                    Don't connect
                </button>
            </div>
        </SimplePage>
    );
}
