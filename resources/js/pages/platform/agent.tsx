import { useForm, usePage } from '@inertiajs/react';
import { useCallback } from 'react';

import InputError from '@/components/input-error';
import { Turnstile } from '@/components/soldly/turnstile';

import { AgentCard, type AgentCardData } from '@/components/soldly/agent-card';
import { PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';
import { TestMobileHint } from '@/components/soldly/test-mobile-hint';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

interface ServicesState {
    available: boolean;
    lines: { name: string; price: string; includes: string[] }[] | null;
    note: string | null;
    codeSentBy: 'sms' | 'email' | null;
    consent: string;
}

interface AgentProps {
    agent: AgentCardData & { bio: string | null; tagline: string | null; licence: string | null; agency_website?: string | null };
    homes: PropertyCardData[];
    services?: ServicesState;
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';
const button = 'bg-brand-ink inline-flex min-h-11 items-center justify-center rounded-full px-6 text-sm font-semibold text-white';

/** Services and fees, shown once the seller confirms their mobile (Sprint 35.6). */
function Services({ url, name, services }: { url: string; name: string; services: ServicesState }) {
    const details = useForm({ name: '', email: '', phone: '', place: '', consent: false as boolean, 'cf-turnstile-response': '' });
    const verify = useForm({ code: '' });
    const onToken = useCallback((token: string) => details.setData('cf-turnstile-response', token), [details]);

    if (services.lines) {
        return (
            <section aria-labelledby="services-heading" className="mt-10">
                <h2 id="services-heading" className="text-2xl font-bold">
                    Services and fees
                </h2>
                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                    {services.lines.map((l) => (
                        <div key={l.name} className="border-brand-line rounded-2xl border bg-white p-4">
                            <h3 className="font-semibold">{l.name}</h3>
                            <p className="mt-1 text-lg font-semibold">{l.price}</p>
                            {l.includes.length > 0 && (
                                <ul className="text-brand-muted mt-2 list-disc space-y-1 pl-5 text-sm">
                                    {l.includes.map((i) => (
                                        <li key={i}>{i}</li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    ))}
                </div>
                {services.note && <p className="text-brand-muted mt-3 text-sm">{services.note}</p>}
                <p className="mt-3 text-sm">{name} has your details and will be in touch. Prices are set by the agent.</p>
            </section>
        );
    }

    return (
        <section aria-labelledby="services-heading" className="bg-brand-cream mt-10 rounded-2xl p-5">
            <h2 id="services-heading" className="text-2xl font-bold">
                See {name}’s services and fees
            </h2>
            {services.codeSentBy ? (
                <form
                    className="mt-4 max-w-sm space-y-3 text-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        verify.post(`${url}/services/verify`, { preserveScroll: true });
                    }}
                >
                    <p>
                        {services.codeSentBy === 'sms' ? 'We sent a 6-digit code to your mobile.' : 'We emailed you a 6-digit code.'} It lasts 10
                        minutes.
                    </p>
                    <label className="block">
                        <span className="font-medium">Code</span>
                        <input
                            className={field}
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            value={verify.data.code}
                            onChange={(e) => verify.setData('code', e.target.value)}
                        />
                        <InputError message={verify.errors.code} />
                    </label>
                    <button type="submit" className={button} disabled={verify.processing}>
                        Show the services
                    </button>
                </form>
            ) : (
                <form
                    className="mt-4 grid gap-3 text-sm sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        details.post(`${url}/services/code`, { preserveScroll: true });
                    }}
                >
                    <p className="sm:col-span-2">
                        Confirm your mobile number and {name} will see you are a real seller. Only {name} gets your details.
                    </p>
                    <label className="block">
                        <span className="font-medium">Your name</span>
                        <input
                            className={field}
                            autoComplete="name"
                            value={details.data.name}
                            onChange={(e) => details.setData('name', e.target.value)}
                        />
                        <InputError message={details.errors.name} />
                    </label>
                    <label className="block">
                        <span className="font-medium">Email</span>
                        <input
                            type="email"
                            className={field}
                            autoComplete="email"
                            value={details.data.email}
                            onChange={(e) => details.setData('email', e.target.value)}
                        />
                        <InputError message={details.errors.email} />
                    </label>
                    <label className="block">
                        <span className="font-medium">Mobile</span>
                        <input
                            type="tel"
                            className={field}
                            autoComplete="tel"
                            value={details.data.phone}
                            onChange={(e) => details.setData('phone', e.target.value)}
                        />
                        <InputError message={details.errors.phone} />
                        <TestMobileHint onUse={(m) => details.setData('phone', m)} />
                    </label>
                    <label className="block">
                        <span className="font-medium">Your suburb or postcode</span>
                        <input
                            className={field}
                            autoComplete="postal-code"
                            value={details.data.place}
                            onChange={(e) => details.setData('place', e.target.value)}
                        />
                        <InputError message={details.errors.place} />
                    </label>
                    <label className="flex items-start gap-2 sm:col-span-2">
                        <input
                            type="checkbox"
                            className="mt-1"
                            checked={details.data.consent}
                            onChange={(e) => details.setData('consent', e.target.checked)}
                        />
                        <span>{services.consent}</span>
                    </label>
                    <InputError message={details.errors.consent} className="sm:col-span-2" />
                    <div className="sm:col-span-2">
                        <Turnstile onToken={onToken} />
                        <InputError message={details.errors['cf-turnstile-response']} />
                    </div>
                    <div className="sm:col-span-2">
                        <button type="submit" className={button} disabled={details.processing}>
                            Send me a code
                        </button>
                    </div>
                </form>
            )}
        </section>
    );
}

/** An agent's profile on the main site (Sprint 29.3). */
export default function Agent({ agent, homes, services }: AgentProps) {
    const { brand } = usePage<SharedData>().props;

    return (
        <PlatformLayout title={agent.name}>
            <section className="mx-auto grid max-w-6xl gap-8 px-4 py-8 sm:px-6 lg:grid-cols-[1fr_22rem]">
                <div>
                    <p className="text-sm">
                        <a href="/agents" className="underline">
                            Find an agent
                        </a>
                    </p>
                    <h1 className="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">{agent.name}</h1>
                    {agent.tagline && <p className="text-brand-muted mt-2 text-lg">{agent.tagline}</p>}
                    {agent.bio && (
                        <div className="mt-6 space-y-3">
                            {agent.bio.split(/\n{2,}/).map((p, i) => (
                                <p key={i}>{p}</p>
                            ))}
                        </div>
                    )}
                    {agent.licence && <p className="text-brand-muted mt-4 text-sm">Licence {agent.licence}</p>}
                    {services?.available && <Services url={agent.url} name={agent.name} services={services} />}

                    <h2 className="mt-10 text-2xl font-bold">Homes for sale</h2>
                    {homes.length === 0 ? (
                        <p className="text-brand-muted mt-2">{agent.name} has no homes for sale right now.</p>
                    ) : (
                        <div className="mt-4 grid gap-6 sm:grid-cols-2">
                            {homes.map((home) => (
                                <PropertyCard key={home.id} property={home} />
                            ))}
                        </div>
                    )}
                </div>
                <aside className="space-y-4 lg:sticky lg:top-6 lg:self-start">
                    <AgentCard
                        agent={agent}
                        brand={brand?.name ?? 'SoldSolo'}
                        action={
                            <a
                                href={`/appraisal?agents=${agent.id}`}
                                className="bg-brand-ink inline-flex min-h-11 w-full items-center justify-center rounded-full px-6 text-sm font-semibold text-white"
                            >
                                Ask for a free appraisal
                            </a>
                        }
                    />
                    {agent.agency_website && (
                        <a
                            href={agent.agency_website}
                            className="border-brand-ink inline-flex min-h-11 w-full items-center justify-center rounded-full border bg-white px-6 text-sm font-semibold"
                        >
                            Visit agency website
                            {agent.agency && <span className="sr-only">: {agent.agency}</span>}
                        </a>
                    )}
                    <p className="text-brand-muted text-sm">You can add up to two more agents on the next page and compare their advice.</p>
                </aside>
            </section>
        </PlatformLayout>
    );
}
