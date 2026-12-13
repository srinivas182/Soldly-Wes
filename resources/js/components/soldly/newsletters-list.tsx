import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { MarketingTabs } from '@/components/soldly/marketing-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { plural } from '@/lib/plural';

export interface NewsletterReport {
    sent: number;
    delivered: number;
    opened: number;
    clicked: number;
    unsubscribed: number;
    bounced: number;
    complaints: number;
}

export interface NewslettersPageProps {
    newsletters: {
        id: number;
        kind: string;
        kind_label: string;
        subject: string;
        status: string;
        sender: string | null;
        scheduled_at: string | null;
        sent_at: string | null;
        report: NewsletterReport | null;
    }[];
    templates: { key: string; name: string }[];
    market: {
        on: boolean;
        approved: boolean;
        day_of_month: number;
        intro: string;
        sections: Record<string, boolean>;
        section_labels: Record<string, string>;
        preview: string;
    };
    can_manage: boolean;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const statusLabel: Record<string, string> = {
    draft: 'Draft',
    waiting: 'Waiting for approval',
    scheduled: 'Scheduled',
    sending: 'Sending',
    sent: 'Sent',
    cancelled: 'Cancelled',
};

const pct = (n: number, of: number) => (of > 0 ? `${Math.round((n / of) * 100)}%` : '0%');
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' }) : '');

/** Sent, opened, clicked, unsubscribed, bounced and complaints for one send. */
export function ReportLine({ report }: { report: NewsletterReport }) {
    return (
        <p className="text-brand-muted text-sm">
            {plural(report.sent, 'person', 'people')} · opened {pct(report.opened, report.delivered)} · clicked{' '}
            {pct(report.clicked, report.delivered)} · {report.unsubscribed} unsubscribed · {report.bounced} bounced ·{' '}
            {plural(report.complaints, 'complaint')}
        </p>
    );
}

function MarketUpdate({ area, market, canManage }: { area: 'agent' | 'agency'; market: NewslettersPageProps['market']; canManage: boolean }) {
    const [data, setData] = useState({ market_update: market.on, day_of_month: market.day_of_month, intro: market.intro, sections: market.sections });
    const [showPreview, setShowPreview] = useState(false);
    const save = (approve: boolean) => router.put(`/${area}/market-update`, { ...data, approve }, { preserveScroll: true });
    const state = !market.on
        ? 'Off'
        : market.approved
          ? `On: goes on day ${market.day_of_month} of each month`
          : 'Waiting for a principal to approve the template';

    return (
        <SectionCard title="Monthly market update">
            <p className="text-sm">
                Sent automatically from each agent to the people they look after who agreed to marketing: their new and sold listings, prices in their
                suburbs, and one short article drafted by AI.
            </p>
            <p className="mt-2 text-sm font-semibold">{state}</p>
            {canManage && (
                <div className="mt-4 grid gap-3">
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={data.market_update} onChange={(e) => setData({ ...data, market_update: e.target.checked })} />
                        Send the monthly update
                    </label>
                    <label className="text-sm font-medium">
                        Day of the month
                        <input
                            type="number"
                            min={1}
                            max={28}
                            className={field}
                            value={data.day_of_month}
                            onChange={(e) => setData({ ...data, day_of_month: Number(e.target.value) })}
                        />
                    </label>
                    <label className="text-sm font-medium">
                        Opening words ({'{first_name}'} works here)
                        <textarea
                            className={field}
                            rows={4}
                            maxLength={2000}
                            value={data.intro}
                            onChange={(e) => setData({ ...data, intro: e.target.value })}
                        />
                    </label>
                    <fieldset className="text-sm">
                        <legend className="font-medium">What it includes</legend>
                        {Object.entries(market.section_labels).map(([k, label]) => (
                            <label key={k} className="mt-1 flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={!!data.sections[k]}
                                    onChange={(e) => setData({ ...data, sections: { ...data.sections, [k]: e.target.checked } })}
                                />
                                {label}
                            </label>
                        ))}
                    </fieldset>
                    <div className="flex flex-wrap gap-2">
                        <button type="button" className={ghost} onClick={() => save(false)}>
                            Save
                        </button>
                        <button type="button" className={button} onClick={() => save(true)}>
                            {market.approved ? 'Save and keep approved' : 'Approve the template'}
                        </button>
                    </div>
                </div>
            )}
            <button type="button" className={`${ghost} mt-4`} aria-expanded={showPreview} onClick={() => setShowPreview(!showPreview)}>
                {showPreview ? 'Hide example' : 'See an example (last month, your listings)'}
            </button>
            {showPreview && (
                <iframe
                    title="Example market update"
                    srcDoc={market.preview}
                    sandbox=""
                    className="border-brand-line mt-3 h-[640px] w-full rounded-xl border"
                />
            )}
        </SectionCard>
    );
}

/** Newsletters and the monthly market update (Sprint 33.5). */
export function NewslettersList({ area, newsletters, templates, market, can_manage }: NewslettersPageProps & { area: 'agent' | 'agency' }) {
    const start = (template: string) => router.post(`/${area}/newsletters`, { template });

    return (
        <BackOfficeShell area={area} title="Newsletters">
            <PageHeader
                title={area === 'agency' ? 'Brand and marketing' : 'Newsletters'}
                description={
                    area === 'agency'
                        ? 'Newsletters to the people who agreed to hear from you, and each agent’s monthly market update.'
                        : 'Newsletters to the people you look after who agreed to hear from you. Opens and clicks show up on their contact page.'
                }
                actions={
                    area === 'agent' ? (
                        <Link href="/agent/campaigns" className={ghost}>
                            Campaigns
                        </Link>
                    ) : undefined
                }
            />
            {area === 'agency' && <MarketingTabs current="Newsletters" />}
            <FlashStatus />
            <div className="grid gap-5 xl:grid-cols-[1.2fr_1fr]">
                <div className="grid content-start gap-5">
                    <SectionCard title="Start a newsletter">
                        <p className="text-brand-muted mb-3 text-sm">Pick a starting point. You can change every part of it.</p>
                        <div className="flex flex-wrap gap-2">
                            {templates.map((t) => (
                                <button key={t.key} type="button" className={ghost} onClick={() => start(t.key)}>
                                    {t.name}
                                </button>
                            ))}
                        </div>
                    </SectionCard>
                    <SectionCard title="Sent and planned">
                        {newsletters.length === 0 ? (
                            <p className="text-brand-muted text-sm">Nothing yet.</p>
                        ) : (
                            <ul className="divide-brand-line divide-y">
                                {newsletters.map((n) => (
                                    <li key={n.id} className="py-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <Link href={`/${area}/newsletters/${n.id}`} className="font-medium underline">
                                                {n.subject}
                                            </Link>
                                            <span className="text-sm">{statusLabel[n.status] ?? n.status}</span>
                                        </div>
                                        <p className="text-brand-muted text-sm">
                                            {n.kind_label}
                                            {n.sender && area === 'agency' ? ` · from ${n.sender}` : ''}
                                            {n.sent_at ? ` · ${when(n.sent_at)}` : n.scheduled_at ? ` · for ${when(n.scheduled_at)}` : ''}
                                        </p>
                                        {n.report && <ReportLine report={n.report} />}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>
                <MarketUpdate area={area} market={market} canManage={can_manage} />
            </div>
        </BackOfficeShell>
    );
}
