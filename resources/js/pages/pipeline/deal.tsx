import { Link, router } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export interface DealData {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string;
    suburb: string | null;
    property_type: string | null;
    source: string;
    stage: string;
    stage_label: string;
    expected_price: number | null;
    commission_percent: string | null;
    next_action: string | null;
    next_action_at: string | null;
    lost_reason: string | null;
    message: string | null;
    agent: string | null;
    agent_id: number | null;
    contacted: boolean;
    listing_id: string | null;
    created: string;
}

interface DealProps {
    area: 'agency' | 'agent';
    deal: DealData;
    assignments: { agent: string; reason: string; at: string; moved: string | null }[];
}

/** A seller prospect: who, where, where it came from, who has it and why. */
export default function Deal({ area, deal, assignments }: DealProps) {
    return (
        <BackOfficeShell area={area} title={deal.address}>
            <PageHeader title={deal.name} description={`${deal.address} · ${deal.source} · ${deal.stage_label}`} />
            <FlashStatus />
            <SectionCard title="The seller">
                <dl className="grid gap-2 text-sm sm:grid-cols-2">
                    <div>
                        <dt className="text-brand-muted">Phone</dt>
                        <dd>
                            {deal.phone ? (
                                <a href={`tel:${deal.phone}`} className="underline">
                                    {deal.phone}
                                </a>
                            ) : (
                                'Not given'
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-brand-muted">Email</dt>
                        <dd>
                            {deal.email ? (
                                <a href={`mailto:${deal.email}`} className="underline">
                                    {deal.email}
                                </a>
                            ) : (
                                'Not given'
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-brand-muted">Expected price</dt>
                        <dd>{deal.expected_price ? `$${deal.expected_price.toLocaleString('en-AU')}` : 'Not known yet'}</dd>
                    </div>
                    <div>
                        <dt className="text-brand-muted">Agent</dt>
                        <dd>{deal.agent ?? 'Not assigned'}</dd>
                    </div>
                </dl>
                {deal.message && <p className="mt-3 text-sm">They said: {deal.message}</p>}
                {deal.listing_id && area === 'agency' && (
                    <p className="mt-3 text-sm">
                        <Link href={`/agency/listings/${deal.listing_id}/edit`} className="underline">
                            Open the listing
                        </Link>
                    </p>
                )}
                {!deal.contacted && (
                    <div className="mt-4">
                        <button
                            type="button"
                            className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white"
                            onClick={() => router.post(`/${area}/pipeline/${deal.id}/contacted`, {}, { preserveScroll: true })}
                        >
                            I've been in touch
                        </button>
                    </div>
                )}
            </SectionCard>
            <SectionCard title="Who has had this lead">
                <ul className="grid gap-2 text-sm">
                    {assignments.map((a, i) => (
                        <li key={i}>
                            <span className="font-medium">{a.agent}</span>, {a.at}: {a.reason}
                            {a.moved && <span className="text-brand-muted"> · {a.moved}</span>}
                        </li>
                    ))}
                </ul>
            </SectionCard>
        </BackOfficeShell>
    );
}
