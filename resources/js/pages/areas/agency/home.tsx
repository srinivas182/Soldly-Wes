import { useForm } from '@inertiajs/react';
import { Globe, Send } from 'lucide-react';
import { useState } from 'react';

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
import { type Notice, NoticeBanner } from '@/components/soldly/notice-banner';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type Checklist, SetupChecklist } from '@/components/soldly/setup-checklist';
import { listingStatusTone, portalStatusTone, StatusBadge } from '@/components/soldly/status-badge';
import { buttonPrimary, button as outline, StatStrip } from '@/components/soldly/workspace';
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
    website?: { url: string; live: boolean } | null;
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
    website = null,
}: AgencyHomeProps) {
    const [copied, setCopied] = useState(false);
    return (
        <BackOfficeShell area="agency" title="Agency dashboard">
            <PageHeader
                title={agencyName}
                description={new Date().toLocaleDateString('en-AU', { weekday: 'long', day: 'numeric', month: 'long' })}
                actions={
                    <>
                        <a href="/agency/new-leads" className={outline}>
                            New leads
                        </a>
                        <a href="/agency/inbox" className={buttonPrimary}>
                            Open the inbox
                        </a>
                    </>
                }
            />
            {website && (
                <div className="border-brand-line mb-5 flex flex-wrap items-center gap-3 rounded-2xl border bg-white px-4 py-3">
                    <Globe className="text-brand-green size-5 shrink-0" aria-hidden />
                    {website.live ? (
                        <>
                            <span className="min-w-0 flex-1 basis-[calc(100%-2.5rem)] sm:basis-auto">
                                <span className="text-brand-muted block text-xs">Your website</span>
                                <span className="block font-semibold break-all sm:truncate sm:break-normal">
                                    {website.url.replace(/^https?:\/\//, '').replace(/\/$/, '')}
                                </span>
                            </span>
                            <a href={website.url} target="_blank" rel="noreferrer" className={buttonPrimary}>
                                View website<span className="sr-only"> (opens in a new tab)</span>
                            </a>
                            <button
                                type="button"
                                className={outline}
                                onClick={() => {
                                    void navigator.clipboard?.writeText(website.url);
                                    setCopied(true);
                                }}
                            >
                                {copied ? 'Copied' : 'Copy link'}
                            </button>
                        </>
                    ) : (
                        <>
                            <span className="min-w-0 flex-1 text-sm">Your website isn’t live yet.</span>
                            <a href="/agency/storefront" className={buttonPrimary}>
                                Set up your website
                            </a>
                        </>
                    )}
                </div>
            )}
            <NoticeBanner notice={notice} />
            {sreOffer && <SreAutoPublishCard />}
            <SetupChecklist checklist={checklist} />
            {/* Sprint 57.1 (owner, 23 Dec 2026): numbers first, then today's work beside what's on. */}
            <StatStrip
                stats={[
                    { label: 'Needs a reply', value: stats.newEnquiries, tone: stats.newEnquiries > 0 ? 'alert' : 'normal' },
                    { label: 'Active listings', value: stats.activeListings },
                    { label: 'Drafts', value: stats.drafts },
                    { label: 'Team members', value: stats.team },
                ]}
            />
            <div className="mb-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_400px]">
                <div className="grid min-w-0 content-start gap-5">
                    <TodayActions actions={actions} />
                    <WaitingList waiting={waiting} area="agency" />
                </div>
                <div className="grid min-w-0 content-start gap-5">
                    <TodayInspections groups={today} />
                </div>
            </div>
            {week && <WeekTiles week={week} />}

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
