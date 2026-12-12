import { router, useForm } from '@inertiajs/react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { MarketingTabs } from '@/components/soldly/marketing-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

export type CampaignResults = {
    reach: number;
    clicks: number;
    emails: number;
    opened: number;
    email_clicks: number;
    unsubscribed: number;
    texts: number;
    letterboxes: number;
    visits: number;
    leads: number;
};

type Moment = {
    key: string;
    label: string;
    approval: string;
    channels: string[];
    audience: { groups: string[]; nearby: boolean };
    send_hour: number;
};

type Props = {
    moments: Moment[];
    channels: Record<string, string>;
    groups: Record<string, string>;
    smsMoments: string[];
    campaigns: { id: number; moment: string; status: string; address: string | null; created_at: string | null; results: CampaignResults }[];
    connected: boolean;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const approvals: Record<string, string> = { agent: 'The agent approves it', automatic: 'Send automatically', off: 'Off' };
export const statusLabels: Record<string, string> = {
    waiting: 'Waiting for approval',
    scheduled: 'Scheduled',
    sending: 'Sending',
    sent: 'Sent',
    cancelled: 'Cancelled',
};

/** One line of results, in plain words. */
export function resultsLine(r: CampaignResults): string {
    return `${r.reach.toLocaleString()} reached on social · ${r.emails.toLocaleString()} emailed, ${r.opened.toLocaleString()} opened · ${r.visits.toLocaleString()} visits · ${r.leads} ${r.leads === 1 ? 'lead' : 'leads'}`;
}

function MomentSettings({
    moment,
    channels,
    groups,
    smsMoments,
}: {
    moment: Moment;
    channels: Record<string, string>;
    groups: Record<string, string>;
    smsMoments: string[];
}) {
    const form = useForm({
        approval: moment.approval,
        channels: moment.channels,
        groups: moment.audience.groups,
        nearby: moment.audience.nearby,
        send_hour: moment.send_hour,
    });
    const toggle = (key: 'channels' | 'groups', value: string, on: boolean) =>
        form.setData(key, on ? [...form.data[key], value] : form.data[key].filter((v) => v !== value));

    return (
        <SectionCard title={moment.label}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(`/agency/marketing/campaigns/settings/${moment.key}`, { preserveScroll: true });
                }}
                className="grid gap-4 lg:grid-cols-4"
            >
                <label className="block text-sm font-medium">
                    When it happens
                    <select className={field} value={form.data.approval} onChange={(e) => form.setData('approval', e.target.value)}>
                        {Object.entries(approvals).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <fieldset className="text-sm" disabled={form.data.approval === 'off'}>
                    <legend className="font-medium">Channels</legend>
                    {Object.entries(channels)
                        .filter(([k]) => k !== 'sms' || smsMoments.includes(moment.key))
                        .map(([k, v]) => (
                            <label key={k} className="mt-1 flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={form.data.channels.includes(k)}
                                    onChange={(e) => toggle('channels', k, e.target.checked)}
                                />
                                {v}
                            </label>
                        ))}
                </fieldset>
                <fieldset
                    className="text-sm"
                    disabled={form.data.approval === 'off' || !form.data.channels.some((c) => c === 'email' || c === 'sms')}
                >
                    <legend className="font-medium">Who gets the email</legend>
                    {Object.entries(groups).map(([k, v]) => (
                        <label key={k} className="mt-1 flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="size-4"
                                checked={form.data.groups.includes(k)}
                                onChange={(e) => toggle('groups', k, e.target.checked)}
                            />
                            {v}
                        </label>
                    ))}
                    <label className="mt-1 flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.nearby}
                            onChange={(e) => form.setData('nearby', e.target.checked)}
                        />
                        Only people near the property
                    </label>
                    <span className="text-brand-muted mt-1 block text-xs">Only contacts who agreed to marketing. Unsubscribes work at once.</span>
                </fieldset>
                <div className="text-sm">
                    <label className="block font-medium">
                        Send at
                        <select className={field} value={form.data.send_hour} onChange={(e) => form.setData('send_hour', Number(e.target.value))}>
                            {Array.from({ length: 13 }, (_, i) => i + 7).map((h) => (
                                <option key={h} value={h}>
                                    {h <= 12 ? `${h}${h === 12 ? 'pm' : 'am'}` : `${h - 12}pm`}
                                </option>
                            ))}
                        </select>
                    </label>
                    <button
                        type="submit"
                        className="bg-brand-ink mt-3 inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white"
                        disabled={form.processing}
                    >
                        Save
                    </button>
                </div>
            </form>
        </SectionCard>
    );
}

/** "Brand and marketing" → Campaigns (Sprint 12.5). */
export default function CampaignsPage({ moments, channels, groups, smsMoments, campaigns, connected }: Props) {
    return (
        <BackOfficeShell area="agency" title="Campaigns">
            <PageHeader
                title="Brand and marketing"
                description="When a listing goes live or sells, a campaign is ready in a minute: social posts, an email to people who agreed to hear from you, and letterbox pieces."
            />
            <MarketingTabs current="Campaigns" />
            <FlashStatus />
            {!connected && (
                <p className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-xl p-3 text-sm">
                    Connect your Facebook, Instagram or LinkedIn pages under{' '}
                    <a href="/agency/marketing/social" className="font-medium underline">
                        Social accounts
                    </a>{' '}
                    so campaigns can post to them. Until then, a moment that only posts to social media doesn&apos;t make a campaign.
                </p>
            )}
            <div className="space-y-4">
                {moments.map((m) => (
                    <MomentSettings key={m.key} moment={m} channels={channels} groups={groups} smsMoments={smsMoments} />
                ))}
            </div>
            <SectionCard title="Recent campaigns" className="mt-6">
                {campaigns.length === 0 ? (
                    <p className="text-brand-muted text-sm">None yet. They start when a listing goes live or sells.</p>
                ) : (
                    <ul className="divide-y">
                        {campaigns.map((c) => (
                            <li key={c.id} className="py-3 text-sm">
                                <a href={`/agency/campaigns/${c.id}`} className="font-medium underline">
                                    {c.moment}: {c.address}
                                </a>
                                <span className="text-brand-muted">
                                    {' '}
                                    · {statusLabels[c.status] ?? c.status} · {c.created_at}
                                </span>
                                {c.status === 'sent' && <span className="text-brand-muted block">{resultsLine(c.results)}</span>}
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}

export function SocialToggle({ id, enabled }: { id: number; enabled: boolean }) {
    return (
        <label className="flex items-center gap-2 text-sm">
            <input
                type="checkbox"
                className="size-4"
                checked={enabled}
                onChange={(e) => router.put(`/agency/marketing/social/${id}`, { enabled: e.target.checked }, { preserveScroll: true })}
            />
            Campaigns post here
        </label>
    );
}
