import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { IntegrationTabs } from '@/components/soldly/link-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Crm = {
    key: string;
    label: string;
    available: boolean;
    fields: { key: string; label: string; help: string; secret: boolean }[];
    types: string[];
    per_office: boolean;
    paid_api: boolean;
    guide: string | null;
};

type Change = {
    id: number;
    at: string;
    direction: string;
    label: string | null;
    result: string;
    message: string | null;
    fix_url: string | null;
    can_retry: boolean;
};

export type Connection = {
    id: number;
    crm: string;
    label: string;
    office: string | null;
    status: string;
    state: { tone: 'good' | 'busy' | 'bad' | 'neutral'; label: string };
    account_name: string | null;
    types: string[];
    directions: Record<string, string>;
    pushes: boolean;
    staff: { remote_id: string; name: string | null; email: string | null; user_id: number | null }[];
    preview: { counts: Record<string, number>; reviews: { crm: string; soldly: string | null }[]; at: string } | null;
    recheck: { at: string; lines: string[] } | null;
    listing_loop: 'eagle' | 'soldly' | 'unset' | null;
    first_sync_at: string | null;
    undo_until: string | null;
    last_success_at: string | null;
    last_error: string | null;
    failed: number;
    changes: Change[];
    conflicts: { id: number; field: string; record: string; soldly: string | null; crm: string | null; kept: string; at: string }[];
    reviews: { id: number; kind: string; side: string | null; summary: string; at: string }[];
};

export type CrmProps = {
    crms: Crm[];
    connections: Connection[];
    members: { id: number; name: string; email: string }[];
    offices: { id: number; name: string }[];
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const solid = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50';
const ghost = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium';
const tones: Record<string, string> = {
    good: 'bg-emerald-50 text-emerald-800',
    busy: 'bg-sky-50 text-sky-800',
    bad: 'bg-red-50 text-red-800',
    neutral: 'bg-gray-100 text-gray-800',
};
const typeNames: Record<string, string> = {
    contact: 'Contacts',
    listing: 'Listings',
    deal: 'Appraisals and prospects',
    note: 'Notes and activity history',
    activity: 'Enquiries, open-home visits, offers and sale dates',
    task: 'Tasks',
};
const wayNames: Record<string, string> = { both: 'Both ways', to_crm: 'SoldSolo to your CRM', from_crm: 'Your CRM to SoldSolo', off: 'Don’t sync' };
const listingWays: Record<string, string> = {
    to_crm: 'SoldSolo is where listings start',
    from_crm: 'My CRM is where listings start',
    off: 'Don’t sync',
};
const fieldNames: Record<string, string> = {
    email: 'Email',
    mobile: 'Mobile',
    name: 'Name',
    kind: 'Type',
    owner: 'Agent',
    price_min: 'Price',
    headline: 'Headline',
    description: 'Description',
};

function when(iso: string | null): string {
    return iso ? new Date(iso).toLocaleString('en-AU', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : 'never';
}

function ConnectForm({ crm, offices }: { crm: Crm; offices: CrmProps['offices'] }) {
    const form = useForm<{ crm: string; office_id: number | ''; credentials: Record<string, string> }>({
        crm: crm.key,
        office_id: '',
        credentials: {},
    });

    if (!crm.available) {
        return (
            <p className="text-brand-muted text-sm">
                Available soon. We’re waiting for {crm.label} to give SoldSolo access, and we’ll email you when it’s ready.
            </p>
        );
    }

    return (
        <form
            className="space-y-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/agency/crm', { preserveScroll: true });
            }}
        >
            {crm.paid_api && (
                <p className="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                    {crm.label} charges agencies for API access (its Custom Integrations add-on). Check it’s on your {crm.label} plan before you
                    start.
                </p>
            )}
            {crm.guide && (
                <details className="rounded-xl bg-gray-50 p-3 text-sm">
                    <summary className="text-brand-green cursor-pointer underline">
                        Don’t have these yet? Email {crm.label.split(' ')[0]} support
                    </summary>
                    <pre className="mt-2 font-sans whitespace-pre-wrap">{crm.guide}</pre>
                    <button type="button" className={`${ghost} mt-2`} onClick={() => void navigator.clipboard?.writeText(crm.guide ?? '')}>
                        Copy the email
                    </button>
                </details>
            )}
            {crm.per_office && (
                <label className="block text-sm font-medium">
                    Office
                    <select
                        className={field}
                        value={form.data.office_id}
                        onChange={(e) => form.setData('office_id', e.target.value === '' ? '' : Number(e.target.value))}
                    >
                        <option value="">Whole agency</option>
                        {offices.map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            {crm.fields.map((f) => (
                <label key={f.key} className="block text-sm font-medium">
                    {f.label}
                    <input
                        className={field}
                        type={f.secret ? 'password' : 'text'}
                        autoComplete="off"
                        value={form.data.credentials[f.key] ?? ''}
                        onChange={(e) => form.setData('credentials', { ...form.data.credentials, [f.key]: e.target.value })}
                    />
                    <span className="text-brand-muted mt-1 block text-xs font-normal">{f.help}</span>
                </label>
            ))}
            <InputError message={form.errors.credentials ?? form.errors.crm} />
            <button type="submit" className={solid} disabled={form.processing}>
                Connect {crm.label}
            </button>
        </form>
    );
}

function Staff({ c, members }: { c: Connection; members: CrmProps['members'] }) {
    const [links, setLinks] = useState<Record<string, number | null>>(Object.fromEntries(c.staff.map((s) => [s.remote_id, s.user_id])));

    return (
        <SectionCard title="Your team">
            <p className="text-brand-muted mb-3 text-sm">
                Records go to the same agent on both sides. We matched people by email; fix any that are wrong.
            </p>
            <ul className="divide-brand-line divide-y">
                {c.staff.map((s) => (
                    <li key={s.remote_id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span className="text-sm">
                            <span className="font-medium">{s.name ?? s.remote_id}</span>
                            {s.email && <span className="text-brand-muted"> · {s.email}</span>}
                        </span>
                        <label className="text-sm">
                            <span className="sr-only">SoldSolo person for {s.name ?? s.remote_id}</span>
                            <select
                                className={field}
                                value={links[s.remote_id] ?? ''}
                                onChange={(e) => setLinks({ ...links, [s.remote_id]: e.target.value === '' ? null : Number(e.target.value) })}
                            >
                                <option value="">Not in SoldSolo</option>
                                {members.map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </li>
                ))}
            </ul>
            <button
                type="button"
                className={`${ghost} mt-3`}
                onClick={() => router.put(`/agency/crm/${c.id}/staff`, { links }, { preserveScroll: true })}
            >
                Save team matching
            </button>
        </SectionCard>
    );
}

function Directions({ c }: { c: Connection }) {
    const types = [...c.types.filter((t) => t !== 'note'), ...(c.types.includes('note') ? ['note', 'activity'] : [])];
    const [ways, setWays] = useState<Record<string, string>>(c.directions);

    return (
        <SectionCard title="What syncs">
            <div className="grid gap-3 sm:grid-cols-2">
                {types.map((t) => {
                    const options = t === 'listing' ? listingWays : t === 'activity' ? { to_crm: 'Into your CRM', off: 'Don’t send' } : wayNames;
                    return (
                        <label key={t} className="block text-sm font-medium">
                            {typeNames[t] ?? t}
                            <select className={field} value={ways[t] ?? 'off'} onChange={(e) => setWays({ ...ways, [t]: e.target.value })}>
                                {Object.entries(options).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    );
                })}
            </div>
            <p className="text-brand-muted mt-3 text-sm">
                An unsubscribe in either system always reaches the other. Deleted records are never deleted on the other side without you checking.
            </p>
            <button
                type="button"
                className={`${ghost} mt-3`}
                onClick={() => router.put(`/agency/crm/${c.id}/directions`, { directions: ways }, { preserveScroll: true })}
            >
                Save
            </button>
        </SectionCard>
    );
}

function ListingLoopChoice({ c }: { c: Connection }) {
    if (c.listing_loop === null) return null;

    return (
        <SectionCard title="Listing Loop">
            <fieldset>
                <legend className="text-sm">
                    Eagle and SoldSolo can both send your off-market listings to Listing Loop. Which one should, so they don’t arrive twice?
                </legend>
                <div className="mt-2 flex flex-wrap gap-4 text-sm">
                    {(['eagle', 'soldly'] as const).map((who) => (
                        <label key={who} className="flex min-h-11 items-center gap-2">
                            <input
                                type="radio"
                                name={`listing-loop-${c.id}`}
                                checked={c.listing_loop === who}
                                onChange={() =>
                                    router.put(`/agency/crm/${c.id}/directions`, { directions: { listing_loop: who } }, { preserveScroll: true })
                                }
                            />
                            {who === 'eagle' ? 'Eagle sends them' : 'SoldSolo sends them (including pre-market previews)'}
                        </label>
                    ))}
                </div>
            </fieldset>
        </SectionCard>
    );
}

/** Undo the first sync, offered for 7 days; shown on First sync and at the top of the Sync log (QA round 4, X-13). */
function UndoFirstSync({ c }: { c: Connection }) {
    if (!c.first_sync_at) return null;
    const canUndo = c.undo_until !== null && new Date(c.undo_until) > new Date();
    if (!canUndo) {
        return (
            <p className="text-brand-muted mt-2 text-sm">
                Undo is offered for 7 days after the first sync{c.undo_until ? `; it ended ${when(c.undo_until)}` : ''}. To start again, disconnect
                and connect the CRM.
            </p>
        );
    }
    return (
        <button
            type="button"
            className={`${ghost} mt-3`}
            onClick={() =>
                confirm('Undo the first sync? Records it added to SoldSolo are removed and changed details are put back.') &&
                router.post(`/agency/crm/${c.id}/undo`, {}, { preserveScroll: true })
            }
        >
            Undo the first sync (until {when(c.undo_until)})
        </button>
    );
}

function FirstSync({ c }: { c: Connection }) {
    const counts = c.preview?.counts;
    if (c.first_sync_at) {
        return (
            <SectionCard title="First sync">
                <p className="text-sm">Done {when(c.first_sync_at)}.</p>
                <UndoFirstSync c={c} />
            </SectionCard>
        );
    }

    return (
        <SectionCard title="First sync">
            {c.status === 'previewing' && <p className="text-sm">Counting… refresh in a minute.</p>}
            {c.status === 'syncing' && <p className="text-sm">{c.state.label}. You can leave this page.</p>}
            {counts && c.status !== 'syncing' && (
                <div className="space-y-2 text-sm">
                    <p>
                        <strong>{counts.new}</strong> contacts will come into SoldSolo. <strong>{counts.merge}</strong> look like people you already
                        have, so we’ll merge them. <strong>{counts.review}</strong> need you to choose. <strong>{counts.out}</strong> SoldSolo
                        contacts will go to {c.label}.
                        {counts.listings_in > 0 && (
                            <>
                                {' '}
                                <strong>{counts.listings_in}</strong> listings will come in as drafts.
                            </>
                        )}
                    </p>
                    {c.preview!.reviews.length > 0 && (
                        <ul className="text-brand-muted list-disc pl-5">
                            {c.preview!.reviews.map((r, i) => (
                                <li key={i}>
                                    {r.crm} in {c.label} and {r.soldly} in SoldSolo have the same name. You’ll choose after the sync.
                                </li>
                            ))}
                        </ul>
                    )}
                    <p className="text-brand-muted">You can undo it for 7 days.</p>
                </div>
            )}
            <div className="mt-3 flex flex-wrap gap-2">
                {['setup', 'previewed', 'paused'].includes(c.status) && (
                    <button type="button" className={ghost} onClick={() => router.post(`/agency/crm/${c.id}/preview`, {}, { preserveScroll: true })}>
                        {counts ? 'Count again' : 'Preview the first sync'}
                    </button>
                )}
                {c.status === 'previewed' && (
                    <button type="button" className={solid} onClick={() => router.post(`/agency/crm/${c.id}/start`, {}, { preserveScroll: true })}>
                        Start the first sync
                    </button>
                )}
            </div>
        </SectionCard>
    );
}

function Reviews({ c }: { c: Connection }) {
    if (c.reviews.length === 0) return null;
    const choices = (r: Connection['reviews'][number]): [string, string][] =>
        r.kind === 'match'
            ? [
                  ['merged', 'Same person: merge'],
                  ['separate', 'Different people'],
              ]
            : r.side === 'remote'
              ? [
                    ['restore', 'Restore in SoldSolo'],
                    ['archived', 'Leave it archived'],
                ]
              : [['kept', 'OK, I’ll deal with it in the CRM']];

    return (
        <SectionCard title={`Needs a decision (${c.reviews.length})`}>
            <ul className="divide-brand-line divide-y">
                {c.reviews.map((r) => (
                    <li key={r.id} className="py-3">
                        <p className="text-sm">{r.summary}</p>
                        <div className="mt-2 flex flex-wrap gap-2">
                            {choices(r).map(([outcome, label]) => (
                                <button
                                    key={outcome}
                                    type="button"
                                    className={ghost}
                                    onClick={() => router.post(`/agency/crm/reviews/${r.id}`, { outcome }, { preserveScroll: true })}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                    </li>
                ))}
            </ul>
        </SectionCard>
    );
}

function Conflicts({ c }: { c: Connection }) {
    if (c.conflicts.length === 0) return null;

    return (
        <SectionCard title="Changed on both sides">
            <p className="text-brand-muted mb-3 text-sm">The newest change was kept. Use the other value if that was the right one.</p>
            <ul className="divide-brand-line divide-y">
                {c.conflicts.map((x) => (
                    <li key={x.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                        <span>
                            <span className="font-medium">{x.record}</span>, {(fieldNames[x.field] ?? x.field.replace('_', ' ')).toLowerCase()}: kept
                            “{x.kept === 'remote' ? x.crm : x.soldly}” from {x.kept === 'remote' ? c.label : 'SoldSolo'}, instead of “
                            {x.kept === 'remote' ? x.soldly : x.crm}”.
                        </span>
                        <button
                            type="button"
                            className={ghost}
                            onClick={() => router.post(`/agency/crm/conflicts/${x.id}/swap`, {}, { preserveScroll: true })}
                        >
                            Use “{x.kept === 'remote' ? x.soldly : x.crm}”
                        </button>
                    </li>
                ))}
            </ul>
        </SectionCard>
    );
}

function Log({ c }: { c: Connection }) {
    return (
        <SectionCard title="Sync log">
            {c.first_sync_at && (
                <div className="mb-3">
                    <UndoFirstSync c={c} />
                </div>
            )}
            {c.recheck && (
                <div className="mb-3 rounded-xl bg-gray-50 p-3 text-sm">
                    <p className="font-medium">Re-check, {when(c.recheck.at)}</p>
                    {c.recheck.lines.map((l, i) => (
                        <p key={i}>{l}</p>
                    ))}
                </div>
            )}
            {c.changes.length === 0 ? (
                <p className="text-brand-muted text-sm">Nothing synced yet.</p>
            ) : (
                <ul className="divide-brand-line divide-y">
                    {c.changes.map((ch) => (
                        <li key={ch.id} className="flex flex-wrap items-start justify-between gap-2 py-2 text-sm">
                            <span>
                                <span className="text-brand-muted">
                                    {when(ch.at)} · {ch.direction === 'in' ? `From ${c.label}` : `To ${c.label}`} ·{' '}
                                </span>
                                <span className="font-medium">{ch.label}</span>
                                <span className={ch.result === 'failed' ? 'block text-red-700' : 'block'}>{ch.message}</span>
                            </span>
                            <span className="flex gap-2">
                                {ch.fix_url && ch.result === 'failed' && (
                                    <a className="text-brand-green underline" href={ch.fix_url}>
                                        Fix it
                                    </a>
                                )}
                                {ch.can_retry && (
                                    <button
                                        type="button"
                                        className="text-brand-green underline"
                                        onClick={() => router.post(`/agency/crm/changes/${ch.id}/retry`, {}, { preserveScroll: true })}
                                    >
                                        Send again
                                    </button>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </SectionCard>
    );
}

function ConnectionPanel({ c, members }: { c: Connection; members: CrmProps['members'] }) {
    const paused = c.status === 'paused';

    return (
        <div className="space-y-4">
            <SectionCard title={`${c.label}${c.office ? ` · ${c.office}` : ''}`}>
                <div className="flex flex-wrap items-center gap-3">
                    <span className={`rounded-full px-3 py-1 text-sm font-medium ${tones[c.state.tone]}`}>{c.state.label}</span>
                    <span className="text-brand-muted text-sm">
                        {c.account_name} · last synced {when(c.last_success_at)} ·{' '}
                        {c.pushes ? 'changes arrive as they happen' : 'checked every 5 minutes'}
                    </span>
                </div>
                {c.last_error && <p className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-900">{c.last_error}</p>}
                {c.failed > 0 && <p className="mt-2 text-sm">{c.failed} changes didn’t go through this week. The log below says why.</p>}
                <div className="mt-3 flex flex-wrap gap-2">
                    {c.first_sync_at && (
                        <button
                            type="button"
                            className={ghost}
                            onClick={() => router.post(`/agency/crm/${c.id}/recheck`, {}, { preserveScroll: true })}
                        >
                            Re-check everything
                        </button>
                    )}
                    {(c.first_sync_at || paused) && (
                        <button
                            type="button"
                            className={ghost}
                            onClick={() => router.post(`/agency/crm/${c.id}/pause`, { paused: !paused }, { preserveScroll: true })}
                        >
                            {paused ? 'Turn syncing back on' : 'Pause syncing'}
                        </button>
                    )}
                    <button
                        type="button"
                        className={ghost}
                        onClick={() =>
                            confirm(`Disconnect ${c.label}? Records already synced stay in both places.`) &&
                            router.delete(`/agency/crm/${c.id}`, { preserveScroll: true })
                        }
                    >
                        Disconnect
                    </button>
                </div>
            </SectionCard>
            <ListingLoopChoice c={c} />
            <Reviews c={c} />
            <Conflicts c={c} />
            <FirstSync c={c} />
            <Staff c={c} members={members} />
            <Directions c={c} />
            <Log c={c} />
        </div>
    );
}

export default function CrmPage(props: CrmProps) {
    const [chosen, setChosen] = useState<string | null>(null);
    const connectedKeys = props.connections.map((c) => c.crm);
    const crm = props.crms.find((c) => c.key === chosen);
    const canAddOffice = props.connections.some((c) => props.crms.find((x) => x.key === c.crm)?.per_office);

    return (
        <BackOfficeShell area="agency" title="Your CRM">
            <PageHeader
                title="Your CRM"
                description="Keep SoldSolo and your CRM in step: contacts both ways, listings the way you choose, and everything that happens in SoldSolo logged in your CRM."
            />
            <IntegrationTabs current="Your CRM" />
            <FlashStatus />
            <div className="space-y-6">
                {props.connections.map((c) => (
                    <ConnectionPanel key={c.id} c={c} members={props.members} />
                ))}
                {(props.connections.length === 0 || canAddOffice) && (
                    <SectionCard title={props.connections.length === 0 ? 'Connect your CRM' : 'Connect another office'}>
                        <fieldset>
                            <legend className="text-brand-muted mb-3 text-sm">Which CRM does your agency use?</legend>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {props.crms
                                    .filter((c) => props.connections.length === 0 || (c.per_office && connectedKeys.includes(c.key)))
                                    .map((c) => (
                                        <label
                                            key={c.key}
                                            className={`border-brand-line flex min-h-11 cursor-pointer items-center justify-between gap-2 rounded-xl border px-3 py-2 text-sm ${chosen === c.key ? 'ring-brand-green ring-2' : ''}`}
                                        >
                                            <span>
                                                <input
                                                    type="radio"
                                                    name="crm"
                                                    className="mr-2"
                                                    checked={chosen === c.key}
                                                    onChange={() => setChosen(c.key)}
                                                />
                                                {c.label}
                                            </span>
                                            {!c.available && <span className="text-brand-muted text-xs">Available soon</span>}
                                        </label>
                                    ))}
                            </div>
                        </fieldset>
                        {crm && (
                            <div className="mt-4">
                                <ConnectForm crm={crm} offices={props.offices} />
                            </div>
                        )}
                    </SectionCard>
                )}
                <SectionCard title="Your privacy policy">
                    <p className="text-sm">
                        Since 10 December 2026, privacy policies must say when a computer program helps make decisions about people. SoldSolo matches
                        buyers, routes enquiries and drafts for your agents, so your policy should say so. Suggested wording (have your lawyer check
                        it):
                    </p>
                    <details className="mt-2 text-sm">
                        <summary className="text-brand-green cursor-pointer underline">Show the wording</summary>
                        <div className="mt-2 space-y-2 rounded-xl bg-gray-50 p-3">
                            <p className="font-medium">Computer programs that help us make decisions</p>
                            <p>
                                We use SoldSolo to run our sales. SoldSolo matches buyers' saved searches with homes, to decide which homes we tell
                                buyers about and in what order; routes each enquiry to one of our agents, based on the listing, the suburb and who is
                                working; and helps our agents with AI drafts and summaries. Our agents read and decide everything; nothing is sent or
                                decided by the program alone.
                            </p>
                            <p>
                                These use the details you give us and your enquiries, inspections and offers with us. They don't decide whether you
                                can buy or sell a home or the price. To ask about a decision, or to have one of our team look at it again, contact
                                [your privacy contact].
                            </p>
                            <p>We keep our CRM in step with SoldSolo. Both are run for us by their providers, in Australia.</p>
                        </div>
                    </details>
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
