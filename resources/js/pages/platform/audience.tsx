import { Rich } from '@/components/soldly/listed-on';
import { type AgencyPlanData, PlanCards } from '@/components/soldly/price-cards';
import { AreaFull, type ShowcaseArea } from '@/components/soldly/showcase';
import PlatformLayout from '@/layouts/platform-layout';

export interface AudienceProps {
    audience: 'agencies' | 'agents';
    area: ShowcaseArea;
    connect: ShowcaseArea;
    plans: AgencyPlanData[];
}

const copy = {
    agencies: {
        title: 'SoldSolo for agencies',
        lead: 'Run the team, pipeline, portals and website on one system, with home owners near you sent to you as leads.',
        points: [
            'Auto-publish to socialrealestate.ai',
            'Your own sub-domain or domain',
            'Seller leads from home owners near you',
            'Move in free from your current system',
        ],
    },
    agents: {
        title: 'SoldSolo for agents',
        lead: 'Your own website, contacts, calls, newsletters, ads and AI in one back office, whether you’re in an agency or on your own.',
        points: [
            'Auto-publish to socialrealestate.ai',
            'A website of your own',
            'Who to call today, worked out for you',
            'Plans for going independent',
        ],
    },
} as const;

/** One page each for agencies and agents (Sprint 36.3), from the same feature list as the home page. */
export default function Audience({ audience, area, connect, plans }: AudienceProps) {
    const c = copy[audience];

    return (
        <PlatformLayout title={c.title}>
            <section className="mx-auto max-w-6xl px-4 pt-10 pb-12 sm:px-6">
                <h1 className="max-w-3xl text-4xl font-bold tracking-tight sm:text-5xl">{c.title}</h1>
                <p className="text-brand-muted mt-4 max-w-2xl text-lg">{c.lead}</p>
                <ul className="mt-5 flex flex-wrap gap-2 text-sm font-medium">
                    {c.points.map((p) => (
                        <li key={p} className="bg-brand-mint text-brand-green rounded-full px-3 py-1.5">
                            <Rich text={p} />
                        </li>
                    ))}
                </ul>
                <div className="mt-8 flex flex-wrap gap-3">
                    <a href="/agencies/join" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-6 font-semibold text-white">
                        Start a free trial
                    </a>
                    {audience === 'agents' ? (
                        <a
                            href="/go-independent"
                            className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-6 font-semibold"
                        >
                            Going independent? See what you’d keep
                        </a>
                    ) : (
                        <a href="/move" className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-6 font-semibold">
                            Move in free
                        </a>
                    )}
                </div>
            </section>

            <div className="mx-auto max-w-6xl space-y-14 px-4 pb-16 sm:px-6">
                <AreaFull id={audience} area={area} />
                <AreaFull id="connect" area={connect} />
            </div>

            {plans.length > 0 && (
                <section id="pricing" aria-labelledby="audience-pricing" className="bg-brand-cream scroll-mt-6 py-16">
                    <div className="mx-auto max-w-6xl px-4 sm:px-6">
                        <h2 id="audience-pricing" className="text-3xl font-bold tracking-tight">
                            Plans
                        </h2>
                        <p className="text-brand-muted mt-2">Prices include GST. A free trial and no lock-in.</p>
                        <div className="mt-8">
                            <PlanCards plans={plans} />
                        </div>
                    </div>
                </section>
            )}
        </PlatformLayout>
    );
}
