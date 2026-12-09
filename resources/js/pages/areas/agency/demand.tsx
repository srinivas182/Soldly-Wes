import { PipelineTabs } from '@/components/soldly/pipeline-tabs';
import { Users } from 'lucide-react';

import { type BuyerPanel, BuyerDemandPanel } from '@/components/soldly/buyer-demand-panel';
import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface SuburbRow {
    name: string;
    total: number | null;
    bands: Record<string, number | null>;
}

interface ListingRow extends BuyerPanel {
    id: string;
    address: string;
    status: string;
}

/** Buyer demand across the agency's area, and each of its homes with "send to matched buyers". */
export default function AgencyDemand({
    bands,
    suburbs,
    listings,
    threshold,
}: {
    bands: Record<string, string>;
    suburbs: SuburbRow[];
    listings: ListingRow[];
    threshold: number;
}) {
    const few = `Fewer than ${threshold}`;

    return (
        <BackOfficeShell area="agency" title="Listings and pipeline">
            <PipelineTabs current="Buyers" />
            <PageHeader
                title="Buyers for your listings"
                description={`Real buyers with live searches. Counts only, never fewer than ${threshold}, never who.`}
            />
            <FlashStatus />
            <a href="/agency/briefs" className="bg-brand-mint mb-5 flex min-h-12 items-center justify-between rounded-2xl px-4 py-3 font-semibold">
                Buyers wanting homes: see the briefs for your suburbs and answer with a home
                <span aria-hidden>→</span>
            </a>
            <div className="grid gap-5">
                <SectionCard title="Your homes">
                    {listings.length === 0 ? (
                        <EmptyState icon={Users} title="No homes for sale yet">
                            Demand for each of your homes appears here.
                        </EmptyState>
                    ) : (
                        <ul className="grid gap-4 lg:grid-cols-2">
                            {listings.map((l) => (
                                <li key={l.id}>
                                    <p className="font-semibold">{l.address}</p>
                                    <p className="text-brand-muted text-sm">{l.status}</p>
                                    <BuyerDemandPanel panel={l} base={`/agency/listings/${l.id}`} />
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>

                <SectionCard title="Buyers looking in your area">
                    {suburbs.length === 0 ? (
                        <p className="text-brand-muted text-sm">No buyers with live searches in your suburbs yet.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[40rem] text-left text-sm">
                                <caption className="sr-only">Buyers looking, by suburb and top of budget</caption>
                                <thead>
                                    <tr className="border-brand-line border-b">
                                        <th scope="col" className="py-2 pr-3">
                                            Suburb
                                        </th>
                                        <th scope="col" className="py-2 pr-3">
                                            All buyers
                                        </th>
                                        {Object.entries(bands).map(([key, label]) => (
                                            <th key={key} scope="col" className="py-2 pr-3 font-medium">
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {suburbs.map((s) => (
                                        <tr key={s.name} className="border-brand-line border-b">
                                            <th scope="row" className="py-2 pr-3 font-medium">
                                                {s.name}
                                            </th>
                                            <td className="py-2 pr-3">{s.total ?? few}</td>
                                            {Object.keys(bands).map((key) => (
                                                <td key={key} className="py-2 pr-3">
                                                    {s.bands[key] ?? '–'}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
