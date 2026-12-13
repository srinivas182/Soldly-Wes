import { usePage } from '@inertiajs/react';

import { AgentCard, type AgentCardData } from '@/components/soldly/agent-card';
import { PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

interface AgentProps {
    agent: AgentCardData & { bio: string | null; tagline: string | null; licence: string | null };
    homes: PropertyCardData[];
}

/** An agent's profile on the main site (Sprint 29.3). */
export default function Agent({ agent, homes }: AgentProps) {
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
                    <p className="text-brand-muted text-sm">You can add up to two more agents on the next page and compare their advice.</p>
                </aside>
            </section>
        </PlatformLayout>
    );
}
