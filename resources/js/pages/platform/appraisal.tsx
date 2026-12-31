import { useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useCallback, useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import { AddressCombobox, type AddressOption } from '@/components/soldly/address-combobox';
import { type AgentCardData } from '@/components/soldly/agent-card';
import { ChooseAgents } from '@/components/soldly/choose-agents';
import { SuburbInput } from '@/components/soldly/suburb-input';
import { Turnstile } from '@/components/soldly/turnstile';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

interface AppraisalProps {
    agents: AgentCardData[];
    agency: { name: string; slug: string } | null;
    timings: Record<string, string>;
    propertyTypes: Record<string, string>;
    maxPicks: number;
    consent: string;
    /** Consent wording for "match me with agents" (Sprint 29.5). */
    consentMatch: string;
    places: number;
    /** Sprint 71.6: how many covering agents the owner may choose (HQ sets 3 to 5). */
    maxChoices?: number;
    /** Sprint 71.7: a signed-in seller's home and mobile, filled in. */
    prefill?: { address: string; suburb: string; property_type: string; phone: string } | null;
}

/** Address suggestions on the main site (Addressfinder when connected, else suburbs and street parsing). */
async function fetchMainAddresses(query: string): Promise<AddressOption[]> {
    try {
        const response = await fetch(`/suggest/addresses?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
        return response.ok ? ((await response.json()) as { data: AddressOption[] }).data : [];
    } catch {
        return [];
    }
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';

/** Ask for appraisals from the agents (or agency) picked in Find an agent (Sprint 29.3). */
export default function Appraisal({
    agents,
    agency,
    timings,
    propertyTypes,
    maxPicks,
    consent,
    consentMatch,
    places,
    maxChoices = 3,
    prefill = null,
}: AppraisalProps) {
    const { auth } = usePage<SharedData>().props;
    const form = useForm({
        agents: agents.map((a) => a.id),
        agency: agency?.slug ?? '',
        name: auth.user?.name ?? '',
        email: auth.user?.email ?? '',
        phone: prefill?.phone ?? '',
        address: prefill?.address ?? '',
        suburb: prefill?.suburb ?? '',
        property_type: prefill?.property_type ?? '',
        timing: '',
        message: '',
        consent: false as boolean,
        match_agents: [] as number[],
        'cf-turnstile-response': '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const { setData } = form;
    const onToken = useCallback((token: string) => setData('cf-turnstile-response', token), [setData]);
    const chosen = agents.filter((a) => form.data.agents.includes(a.id));
    // Nobody picked: "match me with agents" who cover the suburb (Sprint 29.5).
    const matchMe = chosen.length === 0 && !agency;

    // Sprint 71.6: the agents who cover the suburb, for the owner to choose from.
    const [covering, setCovering] = useState<{ suburb: string | null; agents: AgentCardData[] } | null>(null);
    const suburb = form.data.suburb;
    useEffect(() => {
        if (!matchMe || suburb.trim().length < 3) {
            setCovering(null);
            return;
        }
        const ctrl = new AbortController();
        const t = setTimeout(() => {
            fetch(`/appraisal/agents?suburb=${encodeURIComponent(suburb)}`, { headers: { Accept: 'application/json' }, signal: ctrl.signal })
                .then((r) => (r.ok ? r.json() : null))
                .then((json: { suburb: string | null; agents: AgentCardData[] } | null) => {
                    setCovering(json);
                    setData('match_agents', []);
                })
                .catch(() => undefined);
        }, 400);
        return () => {
            clearTimeout(t);
            ctrl.abort();
        };
    }, [matchMe, suburb, setData]);
    const mustChoose = matchMe && (covering?.agents.length ?? 0) > 0;

    const remove = (id: number) =>
        form.setData(
            'agents',
            form.data.agents.filter((a) => a !== id),
        );
    const [chooseError, setChooseError] = useState<string | null>(null);
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (mustChoose && form.data.match_agents.length === 0) {
            setChooseError('Choose at least one agent.');
            return;
        }
        setChooseError(null);
        form.post('/appraisal');
    };
    // Back to the directory with these agents still picked.
    const addMore = chosen.length > 0 ? `/agents?picked=${chosen.map((a) => a.id).join(',')}` : '/agents';

    return (
        <PlatformLayout title="Ask for a free appraisal">
            <section className="mx-auto max-w-3xl px-4 py-8 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Ask for a free appraisal</h1>
                <p className="text-brand-muted mt-2">
                    An appraisal is a local agent's view of what your home would sell for. It's free, and you don't have to sell.
                </p>

                <div className="border-brand-line mt-6 rounded-2xl border bg-white p-5">
                    <h2 className="font-semibold">Sending to</h2>
                    {agency && chosen.length === 0 && <p className="mt-2">{agency.name}. The agency passes it to the right agent.</p>}
                    {chosen.length > 0 && (
                        <ul className="mt-2 space-y-2">
                            {chosen.map((a) => (
                                <li key={a.id} className="flex flex-wrap items-center justify-between gap-2">
                                    <span>
                                        <span className="font-medium">{a.name}</span>
                                        {a.agency ? <span className="text-brand-muted">, {a.agency}</span> : null}
                                    </span>
                                    <button type="button" onClick={() => remove(a.id)} className="min-h-11 text-sm underline">
                                        Remove {a.name}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {matchMe && (
                        <div className="mt-2 space-y-1">
                            <p className="font-medium">Choose local agents who cover your suburb</p>
                            <p className="text-brand-muted text-sm">
                                Enter your suburb below and choose up to {maxChoices} agents. Only the agents you choose are told.{' '}
                                {places === 1
                                    ? 'The first to accept becomes your agent and contacts you. Nobody else gets your details.'
                                    : `The first ${places} to accept get your details and contact you.`}{' '}
                                Until then, they see only your suburb, the type of home and when you might sell.
                            </p>
                        </div>
                    )}
                    {chosen.length < maxPicks && (
                        <a href={addMore} className="text-brand-green mt-3 inline-flex min-h-11 items-center text-sm font-semibold underline">
                            {matchMe ? 'Or pick agents yourself' : `Add another agent (up to ${maxPicks})`}
                        </a>
                    )}
                    <InputError message={errors.agents} />
                </div>

                <form onSubmit={submit} className="mt-6 space-y-4" noValidate>
                    <fieldset className="border-brand-line space-y-4 rounded-2xl border bg-white p-5 [&>legend+*]:clear-both">
                        {/* Parul, 31 Dec: the heading sits inside its card, like "Sending to" (Sprint 71.8). */}
                        <legend className="float-left mb-1 w-full font-semibold">Your home</legend>
                        <div className="text-sm font-medium">
                            <AddressCombobox
                                fetchSuggestions={fetchMainAddresses}
                                onSelect={(option) => {
                                    if (!option) return;
                                    form.setData((d) => ({
                                        ...d,
                                        address: option.street_address ?? d.address,
                                        suburb: `${option.suburb} ${option.state} ${option.postcode}`,
                                    }));
                                }}
                            />
                        </div>
                        <label className="block text-sm font-medium">
                            Street address
                            <input
                                className={field}
                                value={form.data.address}
                                maxLength={160}
                                autoComplete="street-address"
                                onChange={(e) => form.setData('address', e.target.value)}
                            />
                            <InputError message={errors.address} />
                        </label>
                        <div>
                            <SuburbInput
                                label="Suburb and postcode"
                                labelClassName="block text-sm font-medium"
                                className={field}
                                value={form.data.suburb}
                                suggestUrl="/suggest/suburbs"
                                placeholder="For example, Manly NSW 2095"
                                onChange={(suburb) => form.setData('suburb', suburb)}
                            />
                            <InputError message={errors.suburb} />
                        </div>
                        {matchMe && covering && covering.agents.length > 0 && (
                            <ChooseAgents
                                agents={covering.agents}
                                max={maxChoices}
                                chosen={form.data.match_agents}
                                onChange={(ids) => form.setData('match_agents', ids)}
                                legend={`Agents who cover ${covering.suburb}`}
                            />
                        )}
                        {matchMe && covering && covering.suburb && covering.agents.length === 0 && (
                            <p className="text-sm">No agents cover {covering.suburb} yet. Try a nearby suburb, or pick agents yourself.</p>
                        )}
                        <InputError message={chooseError ?? errors.match_agents} />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="block text-sm font-medium">
                                Type of home (optional)
                                <select
                                    className={field}
                                    value={form.data.property_type}
                                    onChange={(e) => form.setData('property_type', e.target.value)}
                                >
                                    <option value="">Choose…</option>
                                    {Object.entries(propertyTypes).map(([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="block text-sm font-medium">
                                When are you thinking of selling? (optional)
                                <select className={field} value={form.data.timing} onChange={(e) => form.setData('timing', e.target.value)}>
                                    <option value="">Choose…</option>
                                    {Object.entries(timings).map(([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>
                    </fieldset>

                    <fieldset className="border-brand-line space-y-4 rounded-2xl border bg-white p-5 [&>legend+*]:clear-both">
                        {/* Parul, 31 Dec: the heading sits inside its card, like "Sending to" (Sprint 71.8). */}
                        <legend className="float-left mb-1 w-full font-semibold">Your details</legend>
                        <label className="block text-sm font-medium">
                            Name
                            <input
                                className={field}
                                value={form.data.name}
                                maxLength={120}
                                autoComplete="name"
                                onChange={(e) => form.setData('name', e.target.value)}
                            />
                            <InputError message={errors.name} />
                        </label>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <label className="block text-sm font-medium">
                                Email
                                <input
                                    type="email"
                                    className={field}
                                    value={form.data.email}
                                    maxLength={190}
                                    autoComplete="email"
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                                <InputError message={errors.email} />
                            </label>
                            <label className="block text-sm font-medium">
                                Phone (optional)
                                <input
                                    type="tel"
                                    className={field}
                                    value={form.data.phone}
                                    maxLength={32}
                                    autoComplete="tel"
                                    onChange={(e) => form.setData('phone', e.target.value)}
                                />
                                <InputError message={errors.phone} />
                            </label>
                        </div>
                        <label className="block text-sm font-medium">
                            Anything the agents should know? (optional)
                            <textarea
                                className={`${field} min-h-24`}
                                value={form.data.message}
                                maxLength={1000}
                                onChange={(e) => form.setData('message', e.target.value)}
                            />
                        </label>
                    </fieldset>

                    <label className="flex items-start gap-3 text-sm">
                        <input
                            type="checkbox"
                            className="mt-0.5 size-4"
                            checked={form.data.consent}
                            onChange={(e) => form.setData('consent', e.target.checked)}
                        />
                        <span>{matchMe ? consentMatch : consent}</span>
                    </label>
                    <InputError message={errors.consent} />
                    <Turnstile onToken={onToken} />
                    <InputError message={errors['cf-turnstile-response']} />

                    <button
                        type="submit"
                        disabled={form.processing}
                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-6 font-semibold text-white disabled:opacity-60"
                    >
                        Send my request
                    </button>
                </form>
            </section>
        </PlatformLayout>
    );
}
