import { useForm } from '@inertiajs/react';
import { FilePen, Home, MessageSquare, Send, Users } from 'lucide-react';

import {
    type DashboardAction,
    type TodayGroup,
    type WaitingBuyer,
    type WeekNumbers,
    TodayActions,
    TodayInspections,
    WaitingList,
    WeekTiles,
} from '@/components/soldly/action-dashboard';
import { EmptyState } from '@/components/soldly/empty-state';
import { KpiTile } from '@/components/soldly/kpi-tile';
import { type Notice, NoticeBanner } from '@/components/soldly/notice-banner';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type Checklist, SetupChecklist } from '@/components/soldly/setup-checklist';
import { listingStatusTone, portalStatusTone, StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';

interface PortalRow {
    id: string;
    address: string;
    status: string;
    statusLabel: string;
    portals: { portal: string | null; status: string; label: string; error: string | null }[];
}

interface AgencyHomeProps {
    agencyName: string;
    stats: { activeListings: number; drafts: number; newEnquiries: number; team: number };
    portalRows: PortalRow[];
    checklist: Checklist;
    notice: Notice | null;
    actions?: DashboardAction[];
    waiting?: WaitingBuyer[];
    today?: TodayGroup[];
    week?: WeekNumbers;
    sreOffer?: { plan: string } | null;
}

export default function AgencyHome({
    agencyName,
    stats,
    portalRows,
    checklist,
    notice,
    actions = [],
    waiting = [],
    today = [],
    week,
    sreOffer = null,
}: AgencyHomeProps) {
    return (
        <BackOfficeShell area="agency" title="Agency dashboard">
            <PageHeader title={agencyName} description="Your agency at a glance." />
            <NoticeBanner notice={notice} />
            {sreOffer && <SreAutoPublishCard />}
            <SetupChecklist checklist={checklist} />
            <TodayActions actions={actions} />
            <div className="mb-5 grid gap-5 xl:grid-cols-2">
                <WaitingList waiting={waiting} area="agency" />
                <TodayInspections groups={today} />
            </div>
            {week && <WeekTiles week={week} />}

            <div className="mb-5 grid grid-cols-2 gap-3 md:gap-4 xl:grid-cols-4">
                <KpiTile label="Active listings" icon={Home} value={stats.activeListings} />
                <KpiTile label="Drafts" icon={FilePen} value={stats.drafts} />
                <KpiTile
                    label="Needs a reply"
                    icon={MessageSquare}
                    value={stats.newEnquiries}
                    trend={stats.newEnquiries > 0 ? 'up' : 'neutral'}
                    note={stats.newEnquiries > 0 ? 'In your inbox' : undefined}
                />
                <KpiTile label="Team members" icon={Users} value={stats.team} />
            </div>

            <SectionCard title="Portal syndication">
                {portalRows.length === 0 ? (
                    <EmptyState icon={Send} title="No listings yet">
                        Listings and their status on each portal will show here.
                    </EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead>
                                <tr className="text-brand-muted border-brand-line border-b text-left text-xs">
                                    <th scope="col" className="py-2 pr-3 font-semibold">
                                        Listing
                                    </th>
                                    <th scope="col" className="py-2 pr-3 font-semibold">
                                        Status
                                    </th>
                                    <th scope="col" className="py-2 font-semibold">
                                        Portals
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {portalRows.map((row) => (
                                    <tr key={row.id} className="border-brand-line border-b last:border-b-0">
                                        <td className="py-3 pr-3 font-semibold">{row.address}</td>
                                        <td className="py-3 pr-3">
                                            <StatusBadge tone={listingStatusTone[row.status]}>{row.statusLabel}</StatusBadge>
                                        </td>
                                        <td className="py-3">
                                            <div className="flex flex-wrap gap-1.5">
                                                {row.portals.length === 0 && <span className="text-brand-muted">Not sent yet</span>}
                                                {row.portals.map((portal) => (
                                                    <span key={portal.portal} title={portal.error ?? undefined}>
                                                        <StatusBadge tone={portalStatusTone[portal.status]}>
                                                            {portal.portal}: {portal.label}
                                                        </StatusBadge>
                                                    </span>
                                                ))}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}

/** One click to auto-publish every listing to socialrealestate.ai (Sprint 38.1). Never switched on without it. */
function SreAutoPublishCard() {
    const form = useForm({ sre_feed: true });
    return (
        <section
            aria-labelledby="sre-offer"
            className="mb-5 rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm dark:border-emerald-800 dark:bg-emerald-950"
        >
            <h2 id="sre-offer" className="text-base font-semibold">
                Auto-publish to <strong>socialrealestate.ai</strong>
            </h2>
            <p className="mt-1">
                Send every listing to socialrealestate.ai automatically, alongside realestate.com.au and Domain. It is free on your plan and you can
                switch it off any time in Billing.
            </p>
            <button
                type="button"
                disabled={form.processing}
                onClick={() => form.put('/agency/billing/sre-feed', { preserveScroll: true })}
                className="mt-3 rounded-md bg-emerald-700 px-4 py-2 font-medium text-white hover:bg-emerald-800 disabled:opacity-60"
            >
                {form.processing ? 'Switching on…' : 'Switch on auto-publish'}
            </button>
        </section>
    );
}
