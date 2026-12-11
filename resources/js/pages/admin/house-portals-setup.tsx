import { Link } from '@inertiajs/react';
import { Building2 } from 'lucide-react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface SetupProps {
    configured: string | null;
    agencies: { id: number; name: string; licence: string; verified: boolean }[];
}

/**
 * Shown instead of a blank page when no licensed partner agency is set for private sellers'
 * portal listings (Sprint 20.3, manual observation O-04).
 */
export default function HousePortalsSetup({ configured, agencies }: SetupProps) {
    return (
        <BackOfficeShell area="admin" title="Portals for SoldSolo's storefront">
            <PageHeader
                title="Portals for SoldSolo's storefront"
                description="Choose the licensed agency that private sellers' listings are sent to the portals under."
            />
            <SectionCard title="Set-up needed">
                <div className="space-y-3 text-sm leading-relaxed">
                    <p>
                        realestate.com.au, Domain and most other portals only take listings from a licensed real estate agency. Private sellers on
                        SoldSolo Homes are sent to the portals under a partner agency that holds that licence.
                    </p>
                    {configured !== null ? (
                        <p role="alert" className="bg-tone-red-bg text-tone-red-fg rounded-xl px-3 py-2">
                            The server is set to agency {configured}, which does not exist. Check the number below.
                        </p>
                    ) : (
                        <p role="status" className="bg-tone-orange-bg text-tone-orange-fg rounded-xl px-3 py-2">
                            No partner agency is set yet, so approved private listings cannot reach the portals.
                        </p>
                    )}
                    <ol className="list-decimal space-y-1 pl-5">
                        <li>Agree the arrangement with the partner agency and check its licence (Agencies, Mark licence verified).</li>
                        <li>
                            Ask your developer to add <code className="bg-brand-cream rounded px-1">SOLDLY_HOUSE_AGENCY_ID=</code> followed by the
                            agency&apos;s number from the list below to the server settings, and restart the app.
                        </li>
                        <li>Come back to this page to connect each portal account.</li>
                    </ol>
                </div>
            </SectionCard>
            <SectionCard title="Agencies" className="mt-6">
                {agencies.length === 0 ? (
                    <p className="text-brand-muted text-sm">No agencies yet.</p>
                ) : (
                    <ul className="divide-brand-line divide-y text-sm">
                        {agencies.map((a) => (
                            <li key={a.id} className="flex flex-wrap items-center gap-3 py-2.5">
                                <Building2 className="text-brand-muted size-4" aria-hidden="true" />
                                <span className="font-semibold">{a.name}</span>
                                <span className="text-brand-muted">Number {a.id}</span>
                                <span className="text-brand-muted">Licence {a.licence || 'not given'}</span>
                                <span className={a.verified ? 'text-tone-green-fg' : 'text-tone-orange-fg'}>
                                    {a.verified ? 'Licence verified' : 'Licence not checked'}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                <p className="mt-4 text-sm">
                    <Link href="/admin/agencies" className="text-brand-green underline">
                        Open Agencies
                    </Link>
                </p>
            </SectionCard>
        </BackOfficeShell>
    );
}
