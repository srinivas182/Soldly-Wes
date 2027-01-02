import { useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ClipboardCheck, Eye } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import { StatStrip } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

interface Check {
    key: string;
    label: string;
    passed: boolean;
    detail: string | null;
}

interface PendingReview {
    id: number;
    /** Sprint 51.1: who approves it and why. */
    approver?: string;
    /** Sprint 51.1: the buyer page exactly as it will look, for the frame below. */
    preview_url?: string;
    submitted_at: string;
    due_at: string;
    overdue: boolean;
    checks: Check[];
    compliance?: { blocking: { rule: string; label: string; problem: string }[]; can_override: boolean };
    listing: {
        id: string;
        address: string;
        property_type: string;
        bedrooms: number | null;
        bathrooms: number | null;
        headline: string | null;
        description: string | null;
        price_display: string | null;
        photos: number;
        package: string | null;
        seller: string | null;
        seller_email: string | null;
        agency_led?: boolean;
        agent?: string | null;
        agent_email?: string | null;
        ai?: Record<string, 'ai' | 'edited'>;
        score?: number;
        portal_defaults?: string[];
        /** Sprint 71.3: a private seller's included portals and the extras they chose, with the price shown to them. */
        private_portals?: { included: string[]; extras: { key: string; name: string; quoted_cents: number | null }[] } | null;
    };
}

interface ApprovalsProps {
    area: 'agency' | 'admin';
    base: string;
    pending: PendingReview[];
    recent: {
        id: number;
        address: string;
        status: string;
        status_label: string;
        reason: string | null;
        reviewer: string | null;
        reviewed_at: string | null;
    }[];
    agents: { id: number; name: string }[];
    portals: { key: string; name: string }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const when = (iso: string) =>
    new Date(iso).toLocaleString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

const DEVICES = [
    { key: 'phone', label: 'Phone', width: 390 },
    { key: 'tablet', label: 'Tablet', width: 820 },
    { key: 'desktop', label: 'Desktop', width: 1280 },
] as const;

/**
 * The buyer page, exactly as it will look, on a phone, tablet or desktop (Sprint 51.1, owner 21 Dec 2026: "in approval
 * there should be preview to see the listing"). The page is scaled to fit; Approve and Send back stay beside it.
 */
export function BuyerPreview({ url, address }: { url: string; address: string }) {
    const [open, setOpen] = useState(false);
    const [device, setDevice] = useState<(typeof DEVICES)[number]['key']>('desktop');
    const [box, setBox] = useState(0);
    const d = DEVICES.find((x) => x.key === device) ?? DEVICES[2];
    const scale = box > 0 ? Math.min(1, box / d.width) : 1;
    const height = 760;
    return (
        <div className="mt-4">
            <div className="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={() => setOpen((o) => !o)}
                    className="bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-5 text-sm font-semibold text-white"
                >
                    <Eye className="size-4" aria-hidden="true" /> {open ? 'Hide the buyer page' : 'See the buyer page'}
                </button>
                {open && (
                    <div className="inline-flex rounded-full border p-1" role="radiogroup" aria-label="Screen size">
                        {DEVICES.map((x) => (
                            <button
                                key={x.key}
                                type="button"
                                role="radio"
                                aria-checked={device === x.key}
                                onClick={() => setDevice(x.key)}
                                className={`min-h-9 rounded-full px-3 text-sm font-medium ${device === x.key ? 'bg-brand-ink text-white' : ''}`}
                            >
                                {x.label}
                            </button>
                        ))}
                    </div>
                )}
                {open && (
                    <a href={url.replace('?frame=1', '')} target="_blank" rel="noreferrer" className="text-sm font-medium underline">
                        Open full screen
                    </a>
                )}
            </div>
            {open && (
                <div
                    ref={(el) => {
                        if (el && el.clientWidth !== box) setBox(el.clientWidth);
                    }}
                    className="bg-brand-cream mt-3 flex justify-center overflow-hidden rounded-2xl p-3"
                    style={{ height: height * scale + 24 }}
                >
                    <iframe
                        title={`Buyer page for ${address}, ${d.label.toLowerCase()} size`}
                        src={url}
                        loading="lazy"
                        className="shrink-0 rounded-xl border bg-white shadow"
                        style={{ width: d.width, height, transform: `scale(${scale})`, transformOrigin: 'top center' }}
                    />
                </div>
            )}
        </div>
    );
}

function Review({
    review,
    base,
    agents,
    portals,
}: {
    review: PendingReview;
    base: string;
    agents: ApprovalsProps['agents'];
    portals: ApprovalsProps['portals'];
}) {
    const l = review.listing;
    const [mode, setMode] = useState<'view' | 'approve' | 'back'>('view');
    const approve = useForm({
        headline: l.headline ?? '',
        description: l.description ?? '',
        price_display: l.price_display ?? '',
        contact_agent_id: '' as string,
        portals: l.private_portals?.included ?? l.portal_defaults ?? portals.map((p) => p.key),
        compliance_override: '',
        // Sprint 71.3: HQ's price for each extra portal, in dollars before GST (sent as cents).
        extra_prices: Object.fromEntries(
            (l.private_portals?.extras ?? []).map((x) => [x.key, x.quoted_cents === null ? '' : String(x.quoted_cents / 100)]),
        ) as Record<string, string>,
    });
    const blocking = review.compliance?.blocking ?? [];
    const back = useForm({ reason: '' });
    const failed = review.checks.filter((c) => !c.passed).length;

    const submitApprove: FormEventHandler = (e) => {
        e.preventDefault();
        approve.transform((d) => ({
            ...d,
            extra_prices: Object.fromEntries(
                Object.entries(d.extra_prices).map(([k, v]) => [k, v.trim() === '' ? null : Math.round(Number(v) * 100)]),
            ),
        }));
        approve.post(`${base}/${review.id}/approve`, { preserveScroll: true });
    };
    const submitBack: FormEventHandler = (e) => {
        e.preventDefault();
        back.post(`${base}/${review.id}/send-back`, { preserveScroll: true });
    };

    return (
        <li className="border-brand-line rounded-2xl border bg-white p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="text-lg font-semibold">{l.address}</h3>
                    <p className="text-brand-muted text-sm">
                        {[
                            l.property_type,
                            l.bedrooms !== null && `${l.bedrooms} bed`,
                            l.bathrooms !== null && `${l.bathrooms} bath`,
                            l.package && `${l.package} package`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    {(() => {
                        // A private seller's listing shows the seller; the agency's own, its agent (Sprint 48.25).
                        const who = l.agency_led ? l.agent : l.seller;
                        const email = l.agency_led ? l.agent_email : l.seller_email;
                        return (
                            <p className="text-brand-muted text-sm">
                                {l.agency_led ? 'Agent: ' : ''}
                                {who ?? 'Not set'}
                                {email && (
                                    <>
                                        {' · '}
                                        <a href={`mailto:${email}`} className="underline">
                                            {email}
                                        </a>
                                    </>
                                )}
                            </p>
                        );
                    })()}
                </div>
                <div className="text-right text-sm">
                    <StatusBadge tone={review.overdue ? 'red' : 'purple'}>{review.overdue ? 'Overdue' : 'Waiting'}</StatusBadge>
                    <p className="text-brand-muted mt-1">Reply by {when(review.due_at)}</p>
                </div>
            </div>

            {review.approver && (
                <p className="bg-brand-cream mt-3 rounded-xl px-3 py-2 text-sm">
                    <strong>Who approves:</strong> {review.approver}
                </p>
            )}

            {review.preview_url && <BuyerPreview url={review.preview_url} address={l.address} />}

            <div className="mt-4 grid gap-4 lg:grid-cols-[1.2fr_1fr]">
                <div>
                    <p className="font-semibold">{l.headline ?? <span className="text-brand-muted italic">No headline yet</span>}</p>
                    <p className="text-brand-muted mt-1 line-clamp-4 text-sm whitespace-pre-line">{l.description ?? 'No description yet.'}</p>
                    <p className="mt-2 text-sm">
                        {l.price_display ?? 'No price guide'} · {l.photos} photos{l.score !== undefined ? ` · Listing Score ${l.score} of 100` : ''}
                    </p>
                    {l.ai && Object.keys(l.ai).length > 0 && (
                        <p className="mt-1 flex flex-wrap gap-1.5">
                            {Object.entries(l.ai).map(([f, how]) => (
                                <StatusBadge key={f} tone="purple">
                                    {f === 'headline' ? 'Headline' : 'Description'}:{' '}
                                    {how === 'ai' ? 'AI-written' : l.agency_led ? 'AI-written, edited' : 'AI-written, edited by seller'}
                                </StatusBadge>
                            ))}
                        </p>
                    )}
                </div>
                <div>
                    <p className="mb-2 text-sm font-semibold">Automatic checks {failed === 0 ? '(all passed)' : `(${failed} to look at)`}</p>
                    <ul className="space-y-1.5 text-sm">
                        {review.checks.map((c) => (
                            <li key={c.key} className="flex gap-2">
                                {c.passed ? (
                                    <CheckCircle2 className="text-brand-green mt-0.5 size-4 shrink-0" aria-label="Passed" />
                                ) : (
                                    <AlertTriangle className="text-tone-orange-fg mt-0.5 size-4 shrink-0" aria-label="Look at this" />
                                )}
                                <span>
                                    {c.label}
                                    {c.detail && !c.passed && <span className="text-brand-muted block">{c.detail}</span>}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>

            {mode === 'view' && (
                <div className="mt-4 flex flex-wrap gap-3">
                    <button
                        type="button"
                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                        onClick={() => setMode('approve')}
                        aria-label={`Review and approve ${l.address}`}
                    >
                        Review and approve
                    </button>
                    <a
                        href={`${base.replace('/approvals', '/listings')}/${l.id}/edit`}
                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border bg-white px-5 text-sm font-semibold"
                        aria-label={`Open ${l.address} in the Listing Studio`}
                    >
                        Open in Listing Studio
                    </a>
                    <button
                        type="button"
                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border bg-white px-5 text-sm font-semibold"
                        onClick={() => setMode('back')}
                        aria-label={`Send ${l.address} back to the ${l.agency_led ? 'agent' : 'seller'}`}
                    >
                        Send back to the {l.agency_led ? 'agent' : 'seller'}
                    </button>
                </div>
            )}

            {mode === 'approve' && (
                <form onSubmit={submitApprove} className="border-brand-line mt-4 space-y-4 border-t pt-4" noValidate>
                    <div>
                        <label htmlFor={`h-${review.id}`} className="font-medium">
                            Headline
                        </label>
                        <input
                            id={`h-${review.id}`}
                            className={field}
                            value={approve.data.headline}
                            onChange={(e) => approve.setData('headline', e.target.value)}
                        />
                        <InputError message={approve.errors.headline} className="mt-1" />
                    </div>
                    <div>
                        <label htmlFor={`d-${review.id}`} className="font-medium">
                            Description
                        </label>
                        <textarea
                            id={`d-${review.id}`}
                            rows={6}
                            className={field}
                            value={approve.data.description}
                            onChange={(e) => approve.setData('description', e.target.value)}
                        />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor={`p-${review.id}`} className="font-medium">
                                Price guide
                            </label>
                            <input
                                id={`p-${review.id}`}
                                className={field}
                                value={approve.data.price_display}
                                onChange={(e) => approve.setData('price_display', e.target.value)}
                            />
                        </div>
                        {agents.length > 0 && (
                            <div>
                                <label htmlFor={`a-${review.id}`} className="font-medium">
                                    Contact agent
                                </label>
                                <select
                                    id={`a-${review.id}`}
                                    className={field}
                                    value={approve.data.contact_agent_id}
                                    onChange={(e) => approve.setData('contact_agent_id', e.target.value)}
                                >
                                    <option value="">
                                        {l.agency_led ? `${l.agent ?? 'The lead agent'} (leads it)` : 'The seller handles enquiries'}
                                    </option>
                                    {agents.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={approve.errors.contact_agent_id} className="mt-1" />
                            </div>
                        )}
                    </div>
                    {l.private_portals && l.private_portals.extras.length > 0 && (
                        <fieldset>
                            <legend className="font-medium">Extra portals the seller chose</legend>
                            <p className="text-brand-muted text-sm">
                                Confirm each price before GST. The listing goes live on the included portals now; these wait until the seller pays.
                            </p>
                            <div className="mt-2 space-y-2">
                                {l.private_portals.extras.map((x) => (
                                    <label key={x.key} className="flex flex-wrap items-center gap-3 text-sm">
                                        <span className="w-48 font-medium">{x.name}</span>
                                        <span className="flex items-center gap-1">
                                            $
                                            <input
                                                type="number"
                                                inputMode="decimal"
                                                min={0}
                                                step="0.01"
                                                aria-label={`Price for ${x.name}, before GST`}
                                                className="border-brand-line w-28 rounded-lg border px-2 py-1"
                                                value={approve.data.extra_prices[x.key] ?? ''}
                                                onChange={(e) =>
                                                    approve.setData('extra_prices', { ...approve.data.extra_prices, [x.key]: e.target.value })
                                                }
                                            />
                                        </span>
                                        <span className="text-brand-muted">
                                            {x.quoted_cents === null ? 'No price in the table: set one' : 'From the price table'}
                                        </span>
                                        {(approve.errors as Record<string, string>)[`extra_prices.${x.key}`] && (
                                            <span className="text-tone-red-fg w-full" role="alert">
                                                {(approve.errors as Record<string, string>)[`extra_prices.${x.key}`]}
                                            </span>
                                        )}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}
                    {portals.length > 0 && (
                        <fieldset>
                            <legend className="font-medium">Portals</legend>
                            <p className="text-brand-muted text-sm">
                                The portals that suit this listing are ticked. It goes to them as soon as you approve.
                            </p>
                            <div className="mt-2 flex flex-wrap gap-x-5 gap-y-2">
                                {portals.map((p) => {
                                    // QA, 2 Jan 2027: the extra portals the seller chose show ticked here too; they go once the seller pays.
                                    const extra = (l.private_portals?.extras ?? []).some((x) => x.key === p.key);
                                    return (
                                        <label key={p.key} className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                className="size-4"
                                                checked={extra || approve.data.portals.includes(p.key)}
                                                disabled={extra}
                                                onChange={(e) =>
                                                    approve.setData(
                                                        'portals',
                                                        e.target.checked
                                                            ? [...approve.data.portals, p.key]
                                                            : approve.data.portals.filter((k) => k !== p.key),
                                                    )
                                                }
                                            />
                                            {p.name}
                                            {extra && <span className="text-brand-muted text-xs">(seller's choice, after they pay)</span>}
                                        </label>
                                    );
                                })}
                            </div>
                        </fieldset>
                    )}
                    {blocking.length > 0 && (
                        <div className="bg-tone-orange-bg text-tone-orange-fg rounded-xl p-4 text-sm" role="note">
                            <p className="font-semibold">Required before this listing goes live</p>
                            <ul className="mt-1 list-disc pl-5">
                                {blocking.map((b) => (
                                    <li key={b.rule}>
                                        {b.label}: {b.problem}
                                    </li>
                                ))}
                            </ul>
                            {review.compliance?.can_override ? (
                                <label className="mt-3 block font-medium">
                                    Publish anyway: say why (recorded in the audit log)
                                    <textarea
                                        className={field}
                                        rows={2}
                                        value={approve.data.compliance_override}
                                        onChange={(e) => approve.setData('compliance_override', e.target.value)}
                                    />
                                </label>
                            ) : (
                                <p className="mt-2">
                                    Send it back so the {l.agency_led ? 'agent' : 'seller'} can add these, or ask a principal to approve it.
                                </p>
                            )}
                        </div>
                    )}
                    <InputError message={(approve.errors as Record<string, string>).compliance} />
                    <InputError message={(approve.errors as Record<string, string>).override_reason} />
                    <InputError message={(approve.errors as Record<string, string>).override} />
                    <InputError message={(approve.errors as Record<string, string>).review} />
                    <div className="flex gap-3">
                        <button
                            type="submit"
                            disabled={approve.processing}
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            Approve and publish
                        </button>
                        <button type="button" className="min-h-11 px-3 text-sm underline" onClick={() => setMode('view')}>
                            Cancel
                        </button>
                    </div>
                </form>
            )}

            {mode === 'back' && (
                <form onSubmit={submitBack} className="border-brand-line mt-4 space-y-3 border-t pt-4" noValidate>
                    <label htmlFor={`r-${review.id}`} className="font-medium">
                        What should the {l.agency_led ? 'agent' : 'seller'} change?
                    </label>
                    <div role="group" aria-label="Common reasons" className="flex flex-wrap gap-2">
                        {SEND_BACK_REASONS.map((r) => (
                            <button
                                key={r}
                                type="button"
                                aria-pressed={back.data.reason.includes(r)}
                                onClick={() => back.setData('reason', addReason(back.data.reason, r))}
                                className="border-brand-line aria-pressed:bg-brand-mint inline-flex min-h-11 items-center rounded-full border px-3 text-sm"
                            >
                                {r}
                            </button>
                        ))}
                    </div>
                    <textarea
                        id={`r-${review.id}`}
                        rows={4}
                        className={field}
                        value={back.data.reason}
                        onChange={(e) => back.setData('reason', e.target.value)}
                        placeholder="For example: please add at least five photos and remove the phone number from the description."
                    />
                    <InputError message={back.errors.reason} />
                    <div className="flex gap-3">
                        <button
                            type="submit"
                            disabled={back.processing}
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            Send back
                        </button>
                        <button type="button" className="min-h-11 px-3 text-sm underline" onClick={() => setMode('view')}>
                            Cancel
                        </button>
                    </div>
                </form>
            )}
        </li>
    );
}

/** Listings waiting for approval, with automatic checks, oldest first. */
/** The reasons reviewers give most, one tap each; they can still write their own (Sprint 69.6). */
const SEND_BACK_REASONS = [
    'Photos are too dark or blurry.',
    'Please add at least five photos.',
    'The price or price guide is missing.',
    "The address doesn't match the title.",
    'Remove phone numbers and emails from the description.',
    'The description needs more detail.',
];

/** Adds a reason on its own line, once. */
export function addReason(current: string, reason: string): string {
    if (current.includes(reason)) return current;
    return current.trim() === '' ? reason : `${current.trimEnd()}\n${reason}`;
}

export default function Approvals({ area, base, pending, recent, agents, portals }: ApprovalsProps) {
    const { flash } = usePage<SharedData>().props;
    const overdue = pending.filter((p) => p.overdue).length;

    return (
        <BackOfficeShell area={area} title="Approvals">
            <PageHeader
                title="Approvals"
                description={`${pending.length} waiting${overdue ? `, ${overdue} overdue` : ''}. Sellers and agents are told to expect a reply within one business day.`}
            />
            {flash.status === 'listing-approved' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    Approved. The seller or agent has been told the listing is live.
                </p>
            )}
            {flash.status === 'listing-sent-back' && (
                <p role="status" className="bg-tone-blue-bg text-tone-blue-fg mb-5 rounded-2xl px-5 py-4 font-medium">
                    Sent back. The seller or agent has your note and can send it again.
                </p>
            )}
            <StatStrip
                stats={[
                    { label: 'Waiting for you', value: pending.length },
                    { label: 'Overdue (over one business day)', value: overdue, tone: overdue > 0 ? 'alert' : 'normal' },
                    { label: 'With checks to fix', value: pending.filter((p) => p.checks.some((c) => !c.passed)).length },
                    { label: 'Reviewed recently', value: recent.length },
                ]}
            />
            {pending.length === 0 ? (
                <EmptyState icon={ClipboardCheck} title="Nothing waiting">
                    Listings appear here when sellers have paid and submitted them, or your agents send theirs for approval.
                </EmptyState>
            ) : (
                <ul className="space-y-4">
                    {pending.map((r) => (
                        <Review key={r.id} review={r} base={base} agents={agents} portals={portals} />
                    ))}
                </ul>
            )}

            {recent.length > 0 && (
                <SectionCard title="Recently reviewed" className="mt-6">
                    <ul className="divide-brand-line divide-y text-sm">
                        {recent.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                <span>
                                    {r.address}
                                    {r.reason && <span className="text-brand-muted block">{r.reason}</span>}
                                </span>
                                <span className="text-brand-muted">
                                    <StatusBadge tone={r.status === 'approved' ? 'green' : 'orange'}>{r.status_label}</StatusBadge> {r.reviewer}
                                </span>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
