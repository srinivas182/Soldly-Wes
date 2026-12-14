import { usePage } from '@inertiajs/react';
import { BadgeCheck } from 'lucide-react';

import { AgentCard, type AgentCardData } from '@/components/soldly/agent-card';
import { PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

interface AgencyProps {
    agency: { name: string; slug: string; about: string | null; logo: string | null; website: string; licence_checked: boolean };
    team: AgentCardData[];
    homes: PropertyCardData[];
}

/** An agency's profile on the main site (Sprint 29.3): the team, homes for sale and an appraisal request. */
export default function Agency({ agency, team, homes }: AgencyProps) {
    const { brand } = usePage<SharedData>().props;

    return (
        <PlatformLayout title={agency.name}>
            <section className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
                <p className="text-sm">
                    <a href="/agents" className="underline">
                        Find an agent
                    </a>
                </p>
                <div className="mt-3 flex flex-wrap items-center gap-4">
                    {agency.logo && <img src={agency.logo} alt="" className="h-14 w-auto" />}
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{agency.name}</h1>
                </div>
                {agency.licence_checked && (
                    <p className="mt-2 inline-flex items-center gap-1 text-sm font-semibold">
                        <BadgeCheck className="text-brand-green size-4" aria-hidden="true" /> Licence checked
                    </p>
                )}
                {agency.about && <p className="mt-4 max-w-3xl whitespace-pre-line">{agency.about}</p>}
                <div className="mt-6 flex flex-wrap gap-3">
                    <a
                        href={`/appraisal?agency=${agency.slug}`}
                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-6 text-sm font-semibold text-white"
                    >
                        Ask {agency.name} for a free appraisal
                    </a>
                    <a
                        href={agency.website}
                        className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-6 text-sm font-semibold"
                    >
                        Visit agency website
                    </a>
                </div>

                {team.length > 0 && (
                    <>
                        <h2 className="mt-10 text-2xl font-bold">The team</h2>
                        <div className="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            {team.map((agent) => (
                                <AgentCard
                                    key={agent.id}
                                    agent={agent}
                                    brand={brand?.name ?? 'SoldSolo'}
                                    action={
                                        <a
                                            href={`/appraisal?agents=${agent.id}`}
                                            className="text-brand-green inline-flex min-h-11 items-center text-sm font-semibold underline"
                                        >
                                            Ask {agent.name} for an appraisal
                                        </a>
                                    }
                                />
                            ))}
                        </div>
                    </>
                )}

                <h2 className="mt-10 text-2xl font-bold">Homes for sale</h2>
                {homes.length === 0 ? (
                    <p className="text-brand-muted mt-2">No homes for sale right now.</p>
                ) : (
                    <div className="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {homes.map((home) => (
                            <PropertyCard key={home.id} property={home} />
                        ))}
                    </div>
                )}
            </section>
        </PlatformLayout>
    );
}
