import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, type ReactNode, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

type StepKey = 'source' | 'team' | 'listings' | 'contacts' | 'live' | 'switch';

export interface AssistProps {
    scope: Record<string, string>;
    price_cents: number;
    is_support: boolean;
    grant: {
        id: number;
        open: boolean;
        until: string;
        notes: string;
        scope: string[];
        assignee: string | null;
        more_time_requested: boolean;
        activity: { at: string; who: string; did: string }[];
    } | null;
}

export interface MoveProps {
    trial_ends_at?: string | null;
    assist?: AssistProps;
    move: {
        source: string;
        source_name: string | null;
        label: string;
        ends_on: string | null;
        status: 'moving' | 'done';
        checklist: Record<string, string>;
        went_live_at: string | null;
        report: {
            at: string;
            live: number;
            held: { id: number; address: string; reasons: string[] }[];
            advice?: { id: number; address: string; notes: string[] }[];
        } | null;
    } | null;
    progress: {
        steps: Record<StepKey, boolean>;
        done: number;
        total: number;
        counts: { members: number; invited: number; waiting: number; live: number; history: number; contacts: number; contact_imports: number };
        crm: { id: number; status: string; sending: boolean } | null;
        days_left: number | null;
    };
    sources: { key: string; label: string; api: boolean }[];
    checklist: { key: string; label: string }[];
    waiting: { id: number; address: string }[];
    request_email: { subject: string; body: string } | null;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const link = 'text-brand-green font-semibold underline';

function Done({ done }: { done: boolean }) {
    return (
        <span
            className={`rounded-full px-2 py-0.5 text-xs font-semibold ${done ? 'bg-tone-green-bg text-tone-green-fg' : 'bg-brand-line text-brand-ink'}`}
        >
            {done ? 'Done' : 'To do'}
        </span>
    );
}

function Step({ n, title, done, children }: { n: number; title: string; done: boolean; children: ReactNode }) {
    return (
        <SectionCard title={`${n}. ${title}`}>
            <div className="space-y-3 text-sm">
                <Done done={done} />
                {children}
            </div>
        </SectionCard>
    );
}

/** Move to SoldSolo from MRI or another CRM: one page from first file to switching the old system off (Sprint 34.1). */
export default function Move({ move, progress, sources, checklist, waiting, request_email, trial_ends_at = null, assist }: MoveProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ source: move?.source ?? 'vaultre', source_name: move?.source_name ?? '', ends_on: move?.ends_on ?? '' });
    const [copied, setCopied] = useState(false);
    const [documentsNote, setDocumentsNote] = useState('');
    const c = progress.counts;

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.put('/agency/move', { preserveScroll: true });
    };
    const copy = () => {
        if (!request_email) return;
        void navigator.clipboard?.writeText(`${request_email.subject}\n\n${request_email.body}`);
        setCopied(true);
    };

    return (
        <BackOfficeShell area="agency" title="Move to SoldSolo">
            <PageHeader
                title="Move to SoldSolo"
                description="Bring your team, listings, sold history and contacts from your old system, go live together, and switch the old system off. You can check each file before anything changes, and undo an import for 7 days."
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <p className="mb-4 text-sm" aria-live="polite">
                <span className="font-semibold">
                    {progress.done} of {progress.total} steps done
                </span>
                {progress.days_left !== null &&
                    (progress.days_left >= 0 ? ` · ${progress.days_left} days until your old system ends` : ' · your old system has ended')}
            </p>

            {trial_ends_at && (
                <p className="bg-tone-gray-bg text-tone-gray-fg mb-4 rounded-xl p-3 text-sm">
                    Your trial runs to {new Date(trial_ends_at).toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' })}.
                    Moving your data now means you try SoldSolo with your own contacts and listings.
                </p>
            )}
            <a href="/agency/move/import" className="bg-brand-cream mb-5 block rounded-xl p-4 text-sm">
                <span className="font-semibold">Bring your data: drop in your old system’s exports</span>
                <span className="text-brand-muted block">
                    Contacts, listings, sold history and notes, in any format. Checked before and after it comes in, and free.
                </span>
            </a>

            {assist && <Assist assist={assist} />}

            <div className="space-y-5">
                <Step n={1} title="Where you are moving from" done={progress.steps.source}>
                    <form onSubmit={save} className="grid gap-3 sm:grid-cols-2">
                        <label className="font-medium">
                            Old system
                            <select className={field} value={form.data.source} onChange={(e) => form.setData('source', e.target.value)}>
                                {sources.map((s) => (
                                    <option key={s.key} value={s.key}>
                                        {s.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.source} />
                        </label>
                        {form.data.source === 'other' && (
                            <label className="font-medium">
                                Its name
                                <input
                                    className={field}
                                    value={form.data.source_name}
                                    onChange={(e) => form.setData('source_name', e.target.value)}
                                />
                            </label>
                        )}
                        <label className="font-medium">
                            The date it ends
                            <input
                                type="date"
                                className={field}
                                value={form.data.ends_on}
                                onChange={(e) => form.setData('ends_on', e.target.value)}
                            />
                            <InputError message={form.errors.ends_on} />
                        </label>
                        <div className="sm:col-span-2">
                            <button type="submit" className={button} disabled={form.processing}>
                                {move ? 'Save' : 'Start the move'}
                            </button>
                        </div>
                    </form>
                    {request_email && (
                        <div className="border-brand-line rounded-xl border p-3">
                            <p className="font-medium">Ask {move?.label} for your data</p>
                            <p className="text-brand-muted">Send this to their support team. It asks for exactly the files the next steps take.</p>
                            <pre className="bg-brand-cream mt-2 max-h-56 overflow-auto rounded-lg p-3 text-xs whitespace-pre-wrap">{`${request_email.subject}\n\n${request_email.body}`}</pre>
                            <div className="mt-2 flex flex-wrap gap-2">
                                <button type="button" className={ghost} onClick={copy}>
                                    {copied ? 'Copied' : 'Copy the email'}
                                </button>
                                <a
                                    className={ghost}
                                    href={`mailto:?subject=${encodeURIComponent(request_email.subject)}&body=${encodeURIComponent(request_email.body)}`}
                                >
                                    Open in my email
                                </a>
                            </div>
                        </div>
                    )}
                </Step>

                {move && (
                    <>
                        <Step n={2} title="Your team" done={progress.steps.team}>
                            <p>
                                {c.members} on the team{c.invited > 0 && `, ${c.invited} invited and not joined yet`}. When you import your listings,
                                you can invite the agents in the file who aren’t on the team yet. Their listings become theirs when they join.
                            </p>
                            <a href="/agency/team" className={link}>
                                Open the team
                            </a>
                        </Step>

                        <Step n={3} title="Listings, photos and sold history" done={progress.steps.listings}>
                            <p>
                                Upload the REAXML file from {move.label}. Current listings arrive as drafts. Sold and leased ones arrive as history:
                                they show as results and are never sent to the portals.
                            </p>
                            <p>
                                {c.waiting} drafts waiting, {c.live} live, {c.history} sold history.
                            </p>
                            <a href="/agency/import" className={link}>
                                Import listings
                            </a>
                        </Step>

                        <Step n={4} title="Contacts" done={progress.steps.contacts}>
                            <p>
                                Upload the contacts CSV. We match the columns for you, including other phone, address, categories, the agent who looks
                                after each person, the date added, and marketing consent. People without consent are kept, but not marketed to.
                            </p>
                            <p>
                                {c.contacts} contacts imported from {c.contact_imports} files.
                            </p>
                            <a href="/agency/contacts" className={link}>
                                Import contacts
                            </a>
                        </Step>

                        {progress.crm && (
                            <SectionCard title={`Your ${move.label} connection`}>
                                <div className="space-y-3 text-sm">
                                    <p>
                                        {progress.crm.sending
                                            ? `SoldSolo is still writing changes back to ${move.label}. Stop that while you move, so nothing is copied twice.`
                                            : `SoldSolo writes nothing back to ${move.label}. Disconnect when you no longer need it.`}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {progress.crm.sending && (
                                            <button
                                                type="button"
                                                className={ghost}
                                                onClick={() => router.post('/agency/move/stop-sending', {}, { preserveScroll: true })}
                                            >
                                                Stop sending to {move.label}
                                            </button>
                                        )}
                                        <button
                                            type="button"
                                            className={ghost}
                                            onClick={() => {
                                                if (window.confirm(`Disconnect from ${move.label}? Everything already here stays.`)) {
                                                    router.post('/agency/move/disconnect', {}, { preserveScroll: true });
                                                }
                                            }}
                                        >
                                            Disconnect
                                        </button>
                                    </div>
                                </div>
                            </SectionCard>
                        )}

                        <Step n={5} title="Go live together" done={progress.steps.live}>
                            <p>
                                When you are ready, every imported draft that passes the usual checks goes live at once (under offer if it was). They
                                keep their portal IDs, so realestate.com.au and Domain update your existing ads rather than add new ones. No new
                                package is needed for listings you already had.
                            </p>
                            {waiting.length > 0 && (
                                <details>
                                    <summary className="cursor-pointer font-medium">{c.waiting} listings waiting</summary>
                                    <ul className="mt-2 list-disc pl-5">
                                        {waiting.map((l) => (
                                            <li key={l.id}>{l.address}</li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                            <label className="block font-medium">
                                State documents already held (optional)
                                <span className="text-brand-muted block font-normal">
                                    Some states need documents before a listing is advertised, such as the Section 32 in Victoria. If your agency
                                    already holds them for these listings, say so here. It is recorded on each listing.
                                </span>
                                <textarea
                                    className={field}
                                    rows={2}
                                    maxLength={500}
                                    value={documentsNote}
                                    onChange={(e) => setDocumentsNote(e.target.value)}
                                />
                            </label>
                            <button
                                type="button"
                                className={button}
                                disabled={c.waiting === 0}
                                onClick={() => {
                                    if (window.confirm(`Put ${c.waiting} listings live now? They go to your portals.`)) {
                                        router.post('/agency/move/go-live', { documents_note: documentsNote }, { preserveScroll: true });
                                    }
                                }}
                            >
                                Go live with {c.waiting} listings
                            </button>
                            {move.report && move.report.held.length > 0 && (
                                <div>
                                    <p className="font-medium">Need a fix first</p>
                                    <ul className="mt-1 space-y-2">
                                        {move.report.held.map((h) => (
                                            <li key={h.id}>
                                                <a href={`/agency/listings/${h.id}/edit`} className={link}>
                                                    {h.address}
                                                </a>
                                                <span className="text-brand-muted block">{h.reasons.join(' · ')}</span>
                                            </li>
                                        ))}
                                    </ul>
                                    <p className="text-brand-muted mt-1">Fix them, then press Go live again.</p>
                                </div>
                            )}
                            {move.report?.advice && move.report.advice.length > 0 && (
                                <details>
                                    <summary className="cursor-pointer font-medium">Live, with suggestions ({move.report.advice.length})</summary>
                                    <ul className="mt-1 space-y-2">
                                        {move.report.advice.map((a) => (
                                            <li key={a.id}>
                                                <a href={`/agency/listings/${a.id}/edit`} className={link}>
                                                    {a.address}
                                                </a>
                                                <span className="text-brand-muted block">{a.notes.join(' · ')}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                        </Step>

                        <Step n={6} title="Switch over" done={progress.steps.switch}>
                            <ul className="space-y-2">
                                {checklist.map((item) => {
                                    const at = move.checklist[item.key];
                                    return (
                                        <li key={item.key}>
                                            <label className="flex items-start gap-2">
                                                <input
                                                    type="checkbox"
                                                    className="mt-1"
                                                    checked={at !== undefined}
                                                    onChange={(e) =>
                                                        router.put(
                                                            '/agency/move/checklist',
                                                            { item: item.key, done: e.target.checked },
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                />
                                                <span>
                                                    {item.label}
                                                    {at && (
                                                        <span className="text-brand-muted block text-xs">
                                                            Done {new Date(at).toLocaleDateString('en-AU', { dateStyle: 'medium' })}
                                                        </span>
                                                    )}
                                                </span>
                                            </label>
                                        </li>
                                    );
                                })}
                            </ul>
                            <a href="/agency/portals" className={link}>
                                Portals
                            </a>
                        </Step>

                        {move.status === 'moving' && progress.done === progress.total && (
                            <button type="button" className={button} onClick={() => router.post('/agency/move/finish', {}, { preserveScroll: true })}>
                                Finish the move
                            </button>
                        )}
                        {move.status === 'done' && <p className="font-semibold">Your move is finished.</p>}
                    </>
                )}
            </div>
        </BackOfficeShell>
    );
}

/** "Ask Soldly to do it" (Sprint 34.5): the principal gives access, sees every step, and ends it. */
function Assist({ assist }: { assist: AssistProps }) {
    const form = useForm<{ notes: string; scope: string[]; agree: boolean }>({ notes: '', scope: Object.keys(assist.scope), agree: false });
    const g = assist.grant;
    const day = (iso: string) => new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short' });
    const btn = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

    if (assist.is_support) {
        return null; // Soldly's team sees the banner instead
    }

    return (
        <SectionCard title={g?.open ? 'Soldly is doing your move' : 'Ask Soldly to do it'} className="mb-5">
            {g?.open ? (
                <div className="space-y-3 text-sm">
                    <p>
                        {g.assignee ? `${g.assignee} from Soldly’s support team` : 'Soldly’s support team'} can do your move steps until{' '}
                        {day(g.until)}. They can’t go live, change billing, approve ads, send newsletters or texts, or export your contacts. Those
                        stay with you.
                    </p>
                    {g.more_time_requested && <p className="text-tone-orange-fg font-medium">The team has asked for a few more days.</p>}
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            className={btn}
                            onClick={() => router.post(`/agency/move/assist/${g.id}/renew`, {}, { preserveScroll: true })}
                        >
                            Give 7 more days
                        </button>
                        <button
                            type="button"
                            className={btn}
                            onClick={() => {
                                if (window.confirm('End Soldly’s access now?'))
                                    router.post(`/agency/move/assist/${g.id}/end`, {}, { preserveScroll: true });
                            }}
                        >
                            End access now
                        </button>
                    </div>
                </div>
            ) : (
                <form
                    className="space-y-3 text-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/agency/move/assist', { preserveScroll: true });
                    }}
                >
                    <p>
                        Soldly’s team does the move with you watching: every step shows here, and you can end it at any time.{' '}
                        {assist.price_cents === 0
                            ? 'Free while we launch.'
                            : `$${(assist.price_cents / 100).toFixed(2)}, added to your first invoice.`}
                    </p>
                    <fieldset>
                        <legend className="font-medium">What would you like us to do?</legend>
                        {Object.entries(assist.scope).map(([key, label]) => (
                            <label key={key} className="mt-1 flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={form.data.scope.includes(key)}
                                    onChange={(e) =>
                                        form.setData('scope', e.target.checked ? [...form.data.scope, key] : form.data.scope.filter((k) => k !== key))
                                    }
                                />
                                {label}
                            </label>
                        ))}
                        <InputError message={form.errors.scope} />
                    </fieldset>
                    <label className="block">
                        <span className="font-medium">Anything we should know?</span>
                        <textarea
                            className="border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2"
                            rows={3}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            placeholder="Our export from Rex is attached in the files we dropped in. Sam has left, so give his listings to Jo."
                        />
                    </label>
                    <label className="flex items-start gap-2">
                        <input type="checkbox" checked={form.data.agree} onChange={(e) => form.setData('agree', e.target.checked)} />
                        <span>
                            Give Soldly’s support team access to do these steps for 7 days. Going live, billing, ads, newsletters, texts and exporting
                            contacts stay with me.
                        </span>
                    </label>
                    <InputError message={form.errors.agree ?? form.errors.notes} />
                    <button
                        type="submit"
                        className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 font-semibold text-white"
                        disabled={form.processing}
                    >
                        Ask Soldly to do it
                    </button>
                </form>
            )}
            {g && g.activity.length > 0 && (
                <div className="mt-4 text-sm">
                    <p className="font-medium">What Soldly’s team did</p>
                    <ul className="mt-1 space-y-1">
                        {g.activity.map((a, i) => (
                            <li key={i}>
                                <span className="text-brand-muted">{day(a.at)}:</span> {a.who} {a.did}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </SectionCard>
    );
}
