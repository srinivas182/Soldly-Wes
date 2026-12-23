import { router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Copy, ExternalLink } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type SrePackageOption } from '@/components/soldly/sre-package-picker';
import { SrePanel, type SrePanelData } from '@/components/soldly/sre-panel';
import { buttonPrimary, PageNote, StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface PortalConnection {
    key: string;
    name: string;
    website: string | null;
    group: string;
    group_label: string;
    ready: boolean;
    connector: string;
    states: string[] | null;
    connected: boolean;
    portal_agency_id: string | null;
    default: boolean;
    delivery: 'feed' | 'ftp';
    ftp: { host: string; username: string; directory: string; has_password: boolean };
    feed_url: string | null;
    last_synced_at: string | null;
    last_error: string | null;
    live: number;
    needs_fix: number;
    waiting: number;
    /** Sprint 31.1: through the agency's own account, or Soldly's. */
    via?: 'own' | 'soldly';
    soldly_route?: boolean;
    /** Sprint 32.2: the Soldly team's approval. */
    soldly_state?: 'requested' | 'approved' | 'declined' | 'suspended' | null;
    soldly_note?: string | null;
}

export interface LaunchSummary {
    fee_cents: number;
    free_left: number;
    launches: { address: string; status: string; amount_cents: number; at: string | null }[];
}

const money = (cents: number) => `$${(cents / 100).toLocaleString('en-AU', { minimumFractionDigits: cents % 100 === 0 ? 0 : 2 })}`;

interface PortalsProps {
    area: 'agency' | 'admin';
    agency: string;
    portals: PortalConnection[];
    groups: Record<string, string>;
    sre?: SrePanelData | null;
    launches?: LaunchSummary | null;
    srePackages?: { packages: SrePackageOption[]; default: string | null; auto?: boolean; payer?: 'agency' | 'agent' } | null;
    /** Sprint 31.3: principals invite agents to set up their own SRE accounts. */
    sreInvite?: boolean;
}

/** The agency's default SRE package for new listings (Sprint 31.2). */
function SreDefault({ sre }: { sre: { packages: SrePackageOption[]; default: string | null; auto?: boolean; payer?: 'agency' | 'agent' } }) {
    return (
        <>
            <label className="block max-w-md text-sm font-medium">
                Default socialrealestate.ai package for new listings
                <select
                    className={field}
                    value={sre.default ?? ''}
                    onChange={(e) => router.put('/agency/sre/default-package', { package: e.target.value || null }, { preserveScroll: true })}
                >
                    <option value="">None: choose on each listing</option>
                    {sre.packages.map((p) => (
                        <option key={p.id} value={p.id}>
                            {p.name} (${(p.price_cents / 100).toLocaleString('en-AU')})
                        </option>
                    ))}
                </select>
                <span className="text-brand-muted mt-1 block font-normal">
                    {sre.auto
                        ? 'Ordered when a listing first goes to socialrealestate.ai, and charged straight away in SRE’s name to the card below.'
                        : 'Ordered when a listing first goes to socialrealestate.ai. They invoice you directly.'}
                </span>
            </label>
            {sre.auto && (
                <label className="mt-3 block max-w-md text-sm font-medium">
                    Who pays for SRE packages
                    <select
                        className={field}
                        value={sre.payer ?? 'agency'}
                        onChange={(e) => router.put('/agency/sre/billing', { payer: e.target.value }, { preserveScroll: true })}
                    >
                        <option value="agency">The agency’s card (the one for your plan)</option>
                        <option value="agent">The agent’s own card</option>
                    </select>
                    <span className="text-brand-muted mt-1 block font-normal">
                        If there’s no card or it’s declined, we email a Pay now link. Unpaid orders are cancelled after 7 days.
                    </span>
                </label>
            )}
        </>
    );
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

function PortalCard({ portal, base, area, feeCents = 0 }: { portal: PortalConnection; base: string; area: 'agency' | 'admin'; feeCents?: number }) {
    const viaSoldly = portal.via === 'soldly';
    const route = area === 'agency' && portal.soldly_route === true;
    const form = useForm({
        portal_agency_id: portal.portal_agency_id ?? '',
        default: portal.default,
        delivery: portal.connector === 'juwai' ? 'ftp' : portal.delivery,
        ftp: { host: portal.ftp.host, username: portal.ftp.username, password: '', directory: portal.ftp.directory },
    });
    const [copied, setCopied] = useState(false);
    const errors = form.errors as Record<string, string | undefined>;
    const reaxml = portal.connector === 'reaxml';
    // Juwai (Sprint 13.5): always by FTP, to the folder Juwai gives the agency.
    const juwai = portal.connector === 'juwai';
    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(`${base}/${portal.key}`, { preserveScroll: true });
    };
    const ftpFields = (
        <div className="grid gap-2 sm:grid-cols-2">
            {(['host', 'username', 'password', 'directory'] as const).map((key) => (
                <label key={key} className="text-sm">
                    {{ host: 'FTP server', username: 'User name', password: 'Password', directory: 'Folder (optional)' }[key]}
                    <input
                        className={field}
                        type={key === 'password' ? 'password' : 'text'}
                        autoComplete="off"
                        placeholder={key === 'password' && portal.ftp.has_password ? 'Saved; leave empty to keep it' : ''}
                        value={form.data.ftp[key]}
                        onChange={(e) => form.setData('ftp', { ...form.data.ftp, [key]: e.target.value })}
                    />
                    <InputError message={errors[`ftp.${key}`]} />
                </label>
            ))}
        </div>
    );

    return (
        <li className="border-brand-line rounded-2xl border bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 className="font-semibold">
                        {portal.name}
                        {portal.states && portal.states.length > 0 && (
                            <span className="text-brand-muted ml-1 text-xs font-normal">({portal.states.join(', ')} only)</span>
                        )}
                    </h3>
                    {portal.website && (
                        <a
                            href={portal.website}
                            target="_blank"
                            rel="noreferrer"
                            className="text-brand-muted inline-flex items-center gap-1 text-xs underline"
                        >
                            {portal.website.replace(/^https?:\/\/(www\.)?/, '')} <ExternalLink className="size-3" aria-hidden="true" />
                            <span className="sr-only">(opens in a new tab)</span>
                        </a>
                    )}
                </div>
                <span
                    className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${portal.connected || viaSoldly ? 'bg-tone-green-bg text-tone-green-fg' : portal.ready ? 'bg-gray-100 text-gray-700' : 'bg-tone-orange-bg text-tone-orange-fg'}`}
                >
                    {viaSoldly
                        ? 'Through Soldly'
                        : portal.connected
                          ? 'Connected'
                          : portal.ready
                            ? 'Not connected'
                            : 'Not confirmed by the portal yet'}
                </span>
            </div>
            {route && (
                <fieldset className="border-brand-line mt-3 rounded-xl border p-3">
                    <legend className="px-1 text-sm font-semibold">How do you list on {portal.name}?</legend>
                    <label className="flex items-start gap-2 py-1 text-sm">
                        <input
                            type="radio"
                            name={`via-${portal.key}`}
                            className="mt-1"
                            checked={!viaSoldly}
                            onChange={() => router.put(`${base}/${portal.key}/route`, { via: 'own' }, { preserveScroll: true })}
                        />
                        <span>
                            <span className="font-medium">With our own {portal.name} account</span>
                            <span className="text-brand-muted block">Your subscription, your branding. No launch fee.</span>
                        </span>
                    </label>
                    <label className="flex items-start gap-2 py-1 text-sm">
                        <input
                            type="radio"
                            name={`via-${portal.key}`}
                            className="mt-1"
                            checked={viaSoldly || portal.soldly_state === 'requested'}
                            disabled={portal.soldly_state === 'suspended'}
                            onChange={() => router.put(`${base}/${portal.key}/route`, { via: 'soldly' }, { preserveScroll: true })}
                        />
                        <span>
                            <span className="font-medium">Through Soldly's account</span>
                            <span className="text-brand-muted block">
                                No {portal.name} subscription needed. The ad shows Soldly's branding with your agent's name, phone and your licence.
                                {feeCents > 0
                                    ? ` ${money(feeCents)} once per listing when it first goes live (realestate.com.au and Domain together).`
                                    : ''}
                            </span>
                        </span>
                    </label>
                    {portal.soldly_state === 'requested' && (
                        <p role="status" className="bg-tone-blue-bg text-tone-blue-fg mt-2 rounded-lg p-2 text-xs">
                            Waiting for Soldly to approve. Your listings keep going through your own account until then.
                        </p>
                    )}
                    {(portal.soldly_state === 'declined' || portal.soldly_state === 'suspended') && (
                        <p role="alert" className="bg-tone-orange-bg text-tone-orange-fg mt-2 rounded-lg p-2 text-xs">
                            {portal.soldly_state === 'declined' ? 'Not approved yet' : 'Paused by Soldly'}
                            {portal.soldly_note ? `: ${portal.soldly_note}` : '.'}
                        </p>
                    )}
                    <p className="text-brand-muted mt-1 text-xs">
                        {portal.soldly_state === 'approved'
                            ? 'Switching moves your live listings over without taking them down.'
                            : 'Soldly checks your agency first; switching then moves your live listings over without taking them down.'}
                    </p>
                </fieldset>
            )}
            {(portal.connected || viaSoldly) && (
                <p className="mt-2 text-sm">
                    {portal.live} live · {portal.waiting} waiting · {portal.needs_fix} need a fix
                    {portal.last_synced_at && (
                        <span className="text-brand-muted">
                            {' '}
                            · last sent{' '}
                            {new Date(portal.last_synced_at).toLocaleString('en-AU', {
                                day: 'numeric',
                                month: 'short',
                                hour: 'numeric',
                                minute: '2-digit',
                            })}
                        </span>
                    )}
                </p>
            )}
            {portal.last_error && (
                <p role="alert" className="bg-tone-red-bg text-tone-red-fg mt-2 rounded-lg p-2 text-sm">
                    {portal.last_error}
                </p>
            )}
            {!viaSoldly && (
                <form onSubmit={save} className="mt-3 space-y-3" noValidate>
                    <label className="block text-sm font-medium">
                        Your {portal.name} agency ID
                        <input
                            className={field}
                            value={form.data.portal_agency_id}
                            onChange={(e) => form.setData('portal_agency_id', e.target.value)}
                            placeholder="As the portal gives it"
                        />
                        <InputError message={errors.portal_agency_id} />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.default}
                            onChange={(e) => form.setData('default', e.target.checked)}
                        />
                        Send new listings here by default
                    </label>
                    {reaxml && (
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">How {portal.name} gets listings</legend>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="radio"
                                    name={`delivery-${portal.key}`}
                                    className="size-4"
                                    checked={form.data.delivery === 'feed'}
                                    onChange={() => form.setData('delivery', 'feed')}
                                />
                                It collects them from our feed address
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="radio"
                                    name={`delivery-${portal.key}`}
                                    className="size-4"
                                    checked={form.data.delivery === 'ftp'}
                                    onChange={() => form.setData('delivery', 'ftp')}
                                />
                                We upload them by FTP
                            </label>
                            {form.data.delivery === 'ftp' && ftpFields}
                        </fieldset>
                    )}
                    {juwai && (
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">Your Juwai FTP details</legend>
                            <p className="text-brand-muted text-sm">
                                Juwai gives these to agencies with a Juwai account. Prices go in US dollars at the Reserve Bank's daily rate.
                            </p>
                            {ftpFields}
                        </fieldset>
                    )}
                    {portal.feed_url && form.data.delivery === 'feed' && (
                        <div className="text-sm">
                            <p className="font-medium">Feed address for {portal.name}</p>
                            <div className="mt-1 flex flex-wrap items-center gap-2">
                                <code className="bg-brand-cream rounded px-2 py-1 text-xs break-all">{portal.feed_url}</code>
                                <button
                                    type="button"
                                    className={ghost}
                                    onClick={() => {
                                        void navigator.clipboard?.writeText(portal.feed_url ?? '');
                                        setCopied(true);
                                    }}
                                >
                                    {copied ? (
                                        <CheckCircle2 className="mr-1 size-4" aria-hidden="true" />
                                    ) : (
                                        <Copy className="mr-1 size-4" aria-hidden="true" />
                                    )}
                                    {copied ? 'Copied' : 'Copy'}
                                </button>
                                <button
                                    type="button"
                                    className={ghost}
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                `Make a new feed address? ${portal.name} will need the new one; the old one stops working.`,
                                            )
                                        ) {
                                            router.post(`${base}/${portal.key}/feed`, {}, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    New address
                                </button>
                            </div>
                        </div>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <button type="submit" disabled={form.processing} className={button}>
                            Save
                        </button>
                        {area === 'agency' && portal.connected && portal.needs_fix + portal.waiting > 0 && (
                            <button
                                type="button"
                                className={ghost}
                                onClick={() => router.post(`${base}/${portal.key}/resend`, {}, { preserveScroll: true })}
                            >
                                Send again
                            </button>
                        )}
                    </div>
                </form>
            )}
        </li>
    );
}

/** Portals: connect each portal, choose the defaults, and see how sending is going. */
export default function Portals({ area, agency, portals, groups, sre = null, launches = null, srePackages = null, sreInvite = false }: PortalsProps) {
    const { flash, auth, name: brandName } = usePage<SharedData>().props;
    const off: string[] = Array.isArray(auth.toolsOff) ? auth.toolsOff : []; // features the plan leaves out (Sprint 38.2)
    const base = area === 'agency' ? '/agency/portals' : '/admin/storefront/portals';
    const request = useForm({ name: '', website: '' });
    const grouped = Object.entries(groups)
        .map(([key, label]) => ({ key, label, items: portals.filter((p) => p.group === key && !(sre && p.connector === 'sre')) }))
        .filter((g) => g.items.length > 0);

    return (
        <BackOfficeShell area={area} title="Portals">
            <PageHeader
                title={area === 'agency' ? 'Portals' : `Portals for SoldSolo's storefront (${agency})`}
                description={`${portals.length} destinations. Connect the ones you use; new listings go to the ticked ones, and you can untick any for a listing.`}
                actions={
                    <a href={area === 'agency' ? '/agency/portal-health' : '/admin/portal-health'} className={buttonPrimary}>
                        Portal health
                    </a>
                }
            />
            <StatStrip
                stats={[
                    { label: 'Connected', value: portals.filter((p) => p.connected || p.via === 'soldly').length },
                    { label: 'Listings live on portals', value: portals.reduce((n, p) => n + p.live, 0) },
                    { label: 'Waiting to go live', value: portals.reduce((n, p) => n + p.waiting, 0) },
                    {
                        label: 'Need fixing',
                        value: portals.reduce((n, p) => n + p.needs_fix, 0),
                        tone: portals.some((p) => p.needs_fix > 0) ? 'alert' : 'normal',
                    },
                ]}
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="space-y-6">
                {sre && <SrePanel sre={sre} area="agency" />}
                {sreInvite && (
                    <SectionCard title="Your agents on socialrealestate.ai">
                        <p className="text-sm">
                            Agents can have their own socialrealestate.ai account, labelled "{brandName} agent", so listings go there under their
                            name. Each agent sees what would be shared and agrees for themselves.
                        </p>
                        <button
                            type="button"
                            onClick={() => router.post('/agency/socialrealestate/invite', {}, { preserveScroll: true })}
                            className={`${ghost} mt-3`}
                        >
                            Invite my agents
                        </button>
                    </SectionCard>
                )}
                {srePackages && srePackages.packages.length > 0 && (
                    <SectionCard title="socialrealestate.ai packages">
                        <SreDefault sre={srePackages} />
                    </SectionCard>
                )}
                {grouped.map((group, i) =>
                    i === 0 ? (
                        <SectionCard key={group.key} title={group.label}>
                            <ul className="grid gap-4 lg:grid-cols-2">
                                {group.items.map((p) => (
                                    <PortalCard key={p.key} portal={p} base={base} area={area} feeCents={launches?.fee_cents ?? 0} />
                                ))}
                            </ul>
                        </SectionCard>
                    ) : (
                        <details key={group.key} className="border-brand-line rounded-2xl border bg-white p-4">
                            <summary className="cursor-pointer font-semibold">
                                {group.label} <span className="text-brand-muted font-normal">({group.items.length})</span>
                            </summary>
                            <ul className="mt-4 grid gap-4 lg:grid-cols-2">
                                {group.items.map((p) => (
                                    <PortalCard key={p.key} portal={p} base={base} area={area} feeCents={launches?.fee_cents ?? 0} />
                                ))}
                            </ul>
                        </details>
                    ),
                )}
                {launches && portals.some((p) => p.via === 'soldly') && (
                    <SectionCard title="Launches through Soldly">
                        <p className="text-sm">
                            {money(launches.fee_cents)} once per listing, when it first goes live on realestate.com.au or Domain through Soldly's
                            account. It goes on your next invoice. If a portal refuses a listing, there is no charge.
                            {launches.free_left > 0 &&
                                ` ${launches.free_left} free ${launches.free_left === 1 ? 'launch' : 'launches'} left this month.`}
                        </p>
                        {launches.launches.length > 0 && (
                            <ul className="divide-brand-line mt-3 divide-y text-sm">
                                {launches.launches.map((l, i) => (
                                    <li key={i} className="flex flex-wrap justify-between gap-2 py-2">
                                        <span>{l.address}</span>
                                        <span className="text-brand-muted">
                                            {l.status === 'free'
                                                ? 'Free launch'
                                                : `${money(l.amount_cents)} · ${l.status === 'charged' ? 'on your invoice' : 'due'}`}
                                            {l.at && ` · ${new Date(l.at).toLocaleDateString('en-AU', { day: 'numeric', month: 'short' })}`}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                )}
                {area === 'agency' && (
                    <SectionCard title="Missing a portal?">
                        <form
                            className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                            onSubmit={(e) => {
                                e.preventDefault();
                                request.post('/agency/portal-requests', { preserveScroll: true, onSuccess: () => request.reset() });
                            }}
                        >
                            <label className="text-sm font-medium">
                                Portal name
                                <input className={field} value={request.data.name} onChange={(e) => request.setData('name', e.target.value)} />
                                <InputError message={request.errors.name} />
                            </label>
                            <label className="text-sm font-medium">
                                Website (optional)
                                <input
                                    className={field}
                                    type="url"
                                    value={request.data.website}
                                    onChange={(e) => request.setData('website', e.target.value)}
                                />
                                <InputError message={request.errors.website} />
                            </label>
                            <button type="submit" disabled={request.processing} className={button}>
                                Ask us to add it
                            </button>
                        </form>
                    </SectionCard>
                )}
            </div>
            {/* Sprint 58.1: related tools at the foot of the page, not above the portals. */}
            <PageNote>
                {area === 'agency' && (
                    <p className="text-sm">
                        {!off.includes('api') && (
                            <>
                                Another website or app wants your listings?{' '}
                                <a href="/agency/api" className="text-brand-green font-semibold underline">
                                    Approve partners on Partners and API
                                </a>
                                {' · '}
                            </>
                        )}
                        Your website needs a file of listings?{' '}
                        <a href="/agency/feeds" className="text-brand-green font-semibold underline">
                            Scheduled feeds
                        </a>
                        {!off.includes('crm') && (
                            <>
                                {' · '}Keep Rex, VaultRE, AgentBox or Eagle in step?{' '}
                                <a href="/agency/crm" className="text-brand-green font-semibold underline">
                                    Your CRM
                                </a>
                            </>
                        )}
                        {' · '}Moving from another CRM?{' '}
                        <a href="/agency/import" className="text-brand-green font-semibold underline">
                            Switch to SoldSolo
                        </a>
                    </p>
                )}
                <p className="text-sm">
                    <a
                        href={area === 'agency' ? '/agency/portal-health' : '/admin/portal-health'}
                        className="text-brand-green font-semibold underline"
                    >
                        Portal health
                    </a>
                    : what is live, waiting or refused on each portal, and how to fix it.
                </p>
            </PageNote>
        </BackOfficeShell>
    );
}
