import { router, usePage } from '@inertiajs/react';
import { type DragEvent, type ReactNode, useEffect, useRef, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

type Kind = 'contacts' | 'listings' | 'notes' | 'open_homes' | 'enquiries' | 'unknown' | 'unreadable' | 'skip';
type ColumnStatus = 'certain' | 'confirm' | 'kept' | 'unmatched' | 'left_out' | 'empty';

interface ImportFile {
    name: string;
    kind: Kind;
    format: string;
    problem: string | null;
    rows: number;
    map: Record<string, string | null> | null;
    status: Record<string, ColumnStatus>;
    reasons: Record<string, string>;
    columns: { header: string; hint: string; samples: string[] }[];
    date_order: 'dmy' | 'mdy' | 'none' | null;
    choices: { value: string; label: string }[];
}

interface Check {
    type: 'file' | 'kind' | 'confirm' | 'dates' | 'columns' | 'addresses' | 'agent' | 'listings';
    message: string;
    file?: number;
    key?: string;
    rows?: { row: number; address: string; street: string; suburb: string }[];
}

interface HistoryBlock {
    rows: number;
    matched: number;
    unmatched: number;
    linked: number;
    sample: { who: string; date: string | null; note: string }[];
}

interface Differences {
    checked: number;
    matched: number;
    merged?: number;
    differences: { record: string; field: string; file: string; soldly: string }[];
}

export interface MoveImportProps {
    vendors: { key: string; label: string; guide: string[]; checked: boolean }[];
    request_email: { subject: string; body: string };
    import: {
        id: number;
        vendor: string;
        vendor_label: string;
        files: ImportFile[];
        preview: {
            contacts: {
                rows: number;
                new: number;
                merge: number;
                skip: number;
                marketing: number;
                sample: { name: string | null; email: string | null; mobile: string | null; action: string }[];
                changes: { file: string; row: number; column: string; value: string; change: string }[];
            } | null;
            listings: {
                rows: number;
                current: number;
                history: number;
                skip: number;
                sample: { address: string; status: string; action: string }[];
                skipped: { address: string; reason: string | null }[];
            } | null;
            notes: {
                rows: number;
                matched: number;
                unmatched: number;
                sample: { who: string; date: string | null; note: string }[];
                unmatched_sample: { file: string; row: number; who: string }[];
            } | null;
            history?: {
                open_homes?: HistoryBlock;
                enquiries?: HistoryBlock;
                new_people: number;
            } | null;
            agents: { key: string; name: string; email: string | null; match: number | null }[];
            agent_map: Record<string, string>;
            check: Check[];
            ready: boolean;
        };
        status: 'preview' | 'importing' | 'done' | 'failed';
        progress: number;
        summary: {
            contacts_created: number;
            contacts_updated: number;
            consents: number;
            notes: number;
            invite_problems: string[];
            history?: { open_homes: number; enquiries: number; linked: number };
            history_pending?: boolean;
            verified?: { contacts: Differences; listings: Differences; notes: { expected: number; found: number }; at: string };
        } | null;
        listings: { status: string; summary: Record<string, number> | null } | null;
        can_undo: boolean;
        undo_until: string | null;
    } | null;
    team: { id: number; name: string }[];
    keep: string;
    from?: string | null;
}

const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium disabled:opacity-60';
const field =
    'border-brand-line focus-visible:ring-brand-green block w-full rounded-lg border bg-white px-2 py-1.5 text-sm outline-none focus-visible:ring-2';
const KIND_LABELS: Record<string, string> = {
    contacts: 'Contacts',
    listings: 'Listings',
    notes: 'Notes',
    open_homes: 'Open-home attendees',
    enquiries: 'Past enquiries',
};

const n = (value: number) => value.toLocaleString('en-AU');

function Screen({ number, title, current, children }: { number: number; title: string; current: boolean; children: ReactNode }) {
    return (
        <SectionCard title={`${number}. ${title}`} className={current ? '' : 'opacity-90'}>
            <div className="space-y-3 text-sm">{children}</div>
        </SectionCard>
    );
}

/** Screen 1: where the agency is coming from, what to export, and the email asking for it. */
function WhereFrom({
    vendors,
    vendor,
    setVendor,
    email,
}: {
    vendors: MoveImportProps['vendors'];
    vendor: string;
    setVendor: (v: string) => void;
    email: MoveImportProps['request_email'];
}) {
    const [copied, setCopied] = useState(false);
    const chosen = vendors.find((v) => v.key === vendor);

    return (
        <>
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3" role="group" aria-label="Your old system">
                {vendors.map((v) => (
                    <button
                        key={v.key}
                        type="button"
                        aria-pressed={vendor === v.key}
                        onClick={() => setVendor(v.key)}
                        className={`min-h-14 rounded-xl border px-3 py-2 text-left font-semibold ${vendor === v.key ? 'border-brand-ink bg-brand-cream' : 'border-brand-line bg-white'}`}
                    >
                        {v.label}
                    </button>
                ))}
            </div>
            {chosen && (
                <div className="border-brand-line rounded-xl border p-3">
                    <p className="font-medium">What to export from {chosen.label}</p>
                    <ul className="mt-1 list-disc space-y-1 pl-5">
                        {chosen.guide.map((line) => (
                            <li key={line}>{line}</li>
                        ))}
                    </ul>
                    {!chosen.checked && chosen.key !== 'other' && (
                        <p className="text-brand-muted mt-2">
                            We haven’t checked exports from {chosen.label} yet, so we’ll show you each column to confirm.
                        </p>
                    )}
                    <details className="mt-2">
                        <summary className="cursor-pointer font-medium">The email asking for your data</summary>
                        <pre className="bg-brand-cream mt-2 max-h-56 overflow-auto rounded-lg p-3 text-xs whitespace-pre-wrap">{`${email.subject}\n\n${email.body}`}</pre>
                        <div className="mt-2 flex flex-wrap gap-2">
                            <button
                                type="button"
                                className={ghost}
                                onClick={() => {
                                    void navigator.clipboard?.writeText(`${email.subject}\n\n${email.body}`);
                                    setCopied(true);
                                }}
                            >
                                {copied ? 'Copied' : 'Copy the email'}
                            </button>
                            <a className={ghost} href={`mailto:?subject=${encodeURIComponent(email.subject)}&body=${encodeURIComponent(email.body)}`}>
                                Open in my email
                            </a>
                        </div>
                    </details>
                </div>
            )}
        </>
    );
}

/** Screen 2's drop box: every file at once, any format. */
function DropFiles({ vendor, errors }: { vendor: string; errors: Record<string, string> }) {
    const input = useRef<HTMLInputElement>(null);
    const [files, setFiles] = useState<File[]>([]);
    const [over, setOver] = useState(false);
    const [sending, setSending] = useState(false);
    const add = (list: FileList | null) => setFiles((current) => [...current, ...Array.from(list ?? [])]);
    const drop = (e: DragEvent) => {
        e.preventDefault();
        setOver(false);
        add(e.dataTransfer.files);
    };
    const send = () => {
        setSending(true);
        router.post('/agency/move/import', { vendor, files }, { forceFormData: true, preserveScroll: true, onFinish: () => setSending(false) });
    };

    return (
        <>
            <div
                onDragOver={(e) => {
                    e.preventDefault();
                    setOver(true);
                }}
                onDragLeave={() => setOver(false)}
                onDrop={drop}
                className={`rounded-xl border-2 border-dashed p-6 text-center ${over ? 'border-brand-ink bg-brand-cream' : 'border-brand-line'}`}
            >
                <p className="font-semibold">Drop your files here</p>
                <p className="text-brand-muted">CSV, Excel, ZIP, REAXML or contact cards. All at once is fine.</p>
                <button type="button" className={`${ghost} mt-3`} onClick={() => input.current?.click()}>
                    Choose files
                </button>
                <input
                    ref={input}
                    type="file"
                    multiple
                    className="sr-only"
                    aria-label="Choose files"
                    accept=".csv,.txt,.tsv,.xlsx,.zip,.xml,.vcf"
                    onChange={(e) => add(e.target.files)}
                />
            </div>
            {files.length > 0 && (
                <ul className="space-y-1">
                    {files.map((f, i) => (
                        <li key={`${f.name}-${i}`} className="flex items-center justify-between gap-2">
                            <span>{f.name}</span>
                            <button type="button" className="text-brand-muted underline" onClick={() => setFiles(files.filter((_, j) => j !== i))}>
                                Remove
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <InputError message={errors.files ?? errors['files.0'] ?? errors.vendor} />
            <button type="button" className={button} disabled={files.length === 0 || !vendor || sending} onClick={send}>
                {sending ? 'Reading your files…' : 'Read my files'}
            </button>
        </>
    );
}

/** What each column holds: certain ones plainly, the rest for the agency to confirm or change. */
function Columns({ importId, index, file, keep }: { importId: number; index: number; file: ImportFile; keep: string }) {
    const [map, setMap] = useState<Record<string, string | null>>(file.map ?? {});
    const changed = Object.keys(map).filter((h) => map[h] !== (file.map ?? {})[h]);
    const waiting = Object.values(file.status).some((s) => s === 'confirm' || s === 'unmatched');
    const label = (value: string | null) =>
        value === null ? 'Leave out' : value === keep ? 'Keep as written' : (file.choices.find((c) => c.value === value)?.label ?? value);

    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <caption className="sr-only">Columns in {file.name}</caption>
                <thead>
                    <tr className="text-brand-muted">
                        <th className="py-1 pr-2 font-medium">Column in your file</th>
                        <th className="py-1 pr-2 font-medium">For example</th>
                        <th className="py-1 font-medium">In SoldSolo</th>
                    </tr>
                </thead>
                <tbody>
                    {file.columns.map((c) => {
                        const status = file.status[c.header];
                        return (
                            <tr key={c.header} className="border-brand-line border-t align-top">
                                <td className="py-2 pr-2 font-medium">{c.header}</td>
                                <td className="text-brand-muted py-2 pr-2">{c.samples.join(', ') || '(empty)'}</td>
                                <td className="py-2">
                                    <select
                                        aria-label={`What "${c.header}" holds`}
                                        className={field}
                                        value={map[c.header] ?? ''}
                                        onChange={(e) => setMap({ ...map, [c.header]: e.target.value === '' ? null : e.target.value })}
                                    >
                                        <option value="">Leave out</option>
                                        {file.kind !== 'listings' && <option value={keep}>Keep as written</option>}
                                        {file.choices.map((choice) => (
                                            <option key={choice.value} value={choice.value}>
                                                {choice.label}
                                            </option>
                                        ))}
                                    </select>
                                    {(status === 'confirm' || status === 'unmatched') && (
                                        <p className="text-tone-orange-fg mt-1">
                                            {file.reasons[c.header] ?? 'We don’t know this column. Say what it holds, or leave it out.'}
                                        </p>
                                    )}
                                    {status === 'kept' && <p className="text-brand-muted mt-1">Kept on each record as written.</p>}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
            <div className="mt-3 flex flex-wrap gap-2">
                {changed.length > 0 && (
                    <button
                        type="button"
                        className={button}
                        onClick={() =>
                            router.put(
                                `/agency/move/import/${importId}/files/${index}/columns`,
                                { map: Object.fromEntries(changed.map((h) => [h, map[h]])) },
                                { preserveScroll: true },
                            )
                        }
                    >
                        Save {changed.length} {changed.length === 1 ? 'change' : 'changes'}
                    </button>
                )}
                {waiting && changed.length === 0 && (
                    <button
                        type="button"
                        className={button}
                        onClick={() => router.post(`/agency/move/import/${importId}/files/${index}/confirm`, {}, { preserveScroll: true })}
                    >
                        These are right
                    </button>
                )}
            </div>
            <p className="sr-only" aria-live="polite">
                {changed.map((h) => `${h}: ${label(map[h])}`).join('. ')}
            </p>
        </div>
    );
}

function CheckItem({
    check,
    data,
    team,
    keep,
}: {
    check: Check;
    data: NonNullable<MoveImportProps['import']>;
    team: MoveImportProps['team'];
    keep: string;
}) {
    const base = `/agency/move/import/${data.id}`;
    const file = check.file !== undefined ? data.files[check.file] : undefined;
    const put = (url: string, body: Record<string, string>) => router.put(`${base}${url}`, body, { preserveScroll: true });

    return (
        <li className="border-brand-line rounded-xl border p-3">
            <p className="font-medium">{check.message}</p>
            <div className="mt-2 space-y-2">
                {check.type === 'kind' && check.file !== undefined && (
                    <div className="flex flex-wrap gap-2">
                        {(['contacts', 'listings', 'notes', 'open_homes', 'enquiries'] as const).map((k) => (
                            <button key={k} type="button" className={ghost} onClick={() => put(`/files/${check.file}/kind`, { kind: k })}>
                                {KIND_LABELS[k]}
                            </button>
                        ))}
                        <button type="button" className={ghost} onClick={() => put(`/files/${check.file}/kind`, { kind: 'skip' })}>
                            Leave this file out
                        </button>
                    </div>
                )}
                {check.type === 'file' && check.file !== undefined && (
                    <button type="button" className={ghost} onClick={() => put(`/files/${check.file}/kind`, { kind: 'skip' })}>
                        Leave this file out
                    </button>
                )}
                {(check.type === 'confirm' || check.type === 'columns') && file && check.file !== undefined && (
                    <Columns importId={data.id} index={check.file} file={file} keep={keep} />
                )}
                {check.type === 'dates' && check.file !== undefined && (
                    <div className="flex flex-wrap gap-2">
                        <button type="button" className={ghost} onClick={() => put(`/files/${check.file}/dates`, { order: 'dmy' })}>
                            Day first: 3/2 is 3 February
                        </button>
                        <button type="button" className={ghost} onClick={() => put(`/files/${check.file}/dates`, { order: 'mdy' })}>
                            Month first: 3/2 is 2 March
                        </button>
                    </div>
                )}
                {check.type === 'addresses' && check.file !== undefined && (
                    <>
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">How we read these addresses</caption>
                            <thead>
                                <tr className="text-brand-muted">
                                    <th className="py-1 pr-2 font-medium">In your file</th>
                                    <th className="py-1 pr-2 font-medium">Street</th>
                                    <th className="py-1 font-medium">Suburb</th>
                                </tr>
                            </thead>
                            <tbody>
                                {(check.rows ?? []).map((r) => (
                                    <tr key={r.row} className="border-brand-line border-t">
                                        <td className="py-1 pr-2">{r.address}</td>
                                        <td className="py-1 pr-2">{r.street}</td>
                                        <td className="py-1">{r.suburb}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <p className="text-brand-muted">
                            If any are wrong, put a comma before the suburb in your file (12 Grove Rd, Ocean Grove VIC) and add it again.
                        </p>
                        <button
                            type="button"
                            className={button}
                            onClick={() => router.post(`${base}/files/${check.file}/confirm`, {}, { preserveScroll: true })}
                        >
                            These are right
                        </button>
                    </>
                )}
                {check.type === 'agent' && check.key !== undefined && (
                    <label className="block max-w-sm">
                        <span className="sr-only">Who looks after these listings</span>
                        <select
                            className={field}
                            defaultValue=""
                            onChange={(e) => e.target.value !== '' && put('/agents', { key: check.key ?? '', choice: e.target.value })}
                        >
                            <option value="" disabled>
                                Choose…
                            </option>
                            {team.map((m) => (
                                <option key={m.id} value={String(m.id)}>
                                    {m.name}
                                </option>
                            ))}
                            <option value="invite">Invite them to the team</option>
                            <option value="none">Nobody yet</option>
                        </select>
                    </label>
                )}
            </div>
        </li>
    );
}

function Preview({ data, team, keep }: { data: NonNullable<MoveImportProps['import']>; team: MoveImportProps['team']; keep: string }) {
    const { contacts, listings, notes, history, check } = data.preview;

    return (
        <>
            <ul className="space-y-1" aria-label="Your files">
                {data.files.map((f, i) => (
                    <li key={`${f.name}-${i}`}>
                        <span className="font-medium">{f.name}</span>{' '}
                        <span className="text-brand-muted">
                            {f.kind === 'skip'
                                ? 'left out'
                                : f.problem
                                  ? 'can’t be read'
                                  : `${KIND_LABELS[f.kind] ?? 'Not sure yet'}${f.rows > 0 ? `, ${n(f.rows)} rows` : ''}`}
                        </span>
                    </li>
                ))}
            </ul>

            <div className="grid gap-3 sm:grid-cols-3">
                {contacts && (
                    <div className="bg-brand-cream rounded-xl p-3">
                        <p className="text-lg font-semibold">{n(contacts.new + contacts.merge)} contacts</p>
                        <p>
                            {n(contacts.rows)} rows: {n(contacts.new)} new, {n(contacts.merge)} merged with ones you have, {n(contacts.skip)} left
                            out.
                        </p>
                        <p>{n(contacts.marketing)} agreed to marketing.</p>
                    </div>
                )}
                {listings && (
                    <div className="bg-brand-cream rounded-xl p-3">
                        <p className="text-lg font-semibold">{n(listings.current + listings.history)} listings</p>
                        <p>
                            {n(listings.rows)} rows: {n(listings.current)} for sale or rent (as drafts), {n(listings.history)} past sales and leases,{' '}
                            {n(listings.skip)} left out.
                        </p>
                    </div>
                )}
                {notes && (
                    <div className="bg-brand-cream rounded-xl p-3">
                        <p className="text-lg font-semibold">{n(notes.matched)} notes</p>
                        <p>
                            {n(notes.rows)} rows: {n(notes.matched)} matched to one contact exactly, {n(notes.unmatched)} left out (no exact match).
                        </p>
                    </div>
                )}
            </div>

            {history && (history.open_homes || history.enquiries) && (
                <div className="bg-brand-cream rounded-xl p-3">
                    <p className="text-lg font-semibold">Open-home and enquiry history</p>
                    {(['open_homes', 'enquiries'] as const).map((k) => {
                        const h = history[k];
                        return h ? (
                            <p key={k}>
                                {KIND_LABELS[k]}: {n(h.rows)} rows: {n(h.matched)} go on a contact’s timeline ({n(h.linked)} linked to a listing),{' '}
                                {n(h.unmatched)} left out.
                            </p>
                        ) : null;
                    })}
                    {history.new_people > 0 && (
                        <p>{n(history.new_people)} people aren’t contacts yet and will be added, with no marketing consent.</p>
                    )}
                    <p className="text-brand-muted">History is only a record: it sends nothing and doesn’t count as new enquiries.</p>
                </div>
            )}

            {check.length > 0 && (
                <div>
                    <h3 className="font-semibold">Check these ({check.length})</h3>
                    <p className="text-brand-muted">Nothing comes in until each one is answered, so nothing is guessed.</p>
                    <ul className="mt-2 space-y-2">
                        {check.map((c, i) => (
                            <CheckItem key={`${c.type}-${c.file ?? c.key ?? i}`} check={c} data={data} team={team} keep={keep} />
                        ))}
                    </ul>
                </div>
            )}

            {(contacts?.sample.length ?? 0) > 0 && (
                <details>
                    <summary className="cursor-pointer font-medium">See some of your contacts</summary>
                    <ul className="mt-2 space-y-1">
                        {contacts?.sample.map((c, i) => (
                            <li key={i}>
                                {c.name ?? '(no name)'} · {c.email ?? c.mobile}
                                {c.action === 'merge' && <span className="text-brand-muted"> · merges with one you have</span>}
                            </li>
                        ))}
                    </ul>
                </details>
            )}
            {(listings?.sample.length ?? 0) > 0 && (
                <details>
                    <summary className="cursor-pointer font-medium">See some of your listings</summary>
                    <ul className="mt-2 space-y-1">
                        {listings?.sample.map((l, i) => (
                            <li key={i}>
                                {l.address} · {l.action === 'history' ? `past ${l.status === 'leased' ? 'lease' : 'sale'}` : 'draft'}
                            </li>
                        ))}
                    </ul>
                </details>
            )}
            {(contacts?.changes.length ?? 0) > 0 && (
                <details>
                    <summary className="cursor-pointer font-medium">Values we tidied or kept as written ({contacts?.changes.length})</summary>
                    <ul className="mt-2 space-y-1">
                        {contacts?.changes.map((c, i) => (
                            <li key={i}>
                                {c.file} row {c.row}, {c.column} “{c.value}”: {c.change}.
                            </li>
                        ))}
                    </ul>
                </details>
            )}
            {data.files.some((f) => f.columns.length > 0 && f.kind !== 'skip') && (
                <details>
                    <summary className="cursor-pointer font-medium">See how every column is matched</summary>
                    <div className="mt-2 space-y-4">
                        {data.files.map((f, i) =>
                            f.columns.length > 0 && f.kind !== 'skip' && f.map ? (
                                <div key={i}>
                                    <p className="font-medium">{f.name}</p>
                                    <Columns importId={data.id} index={i} file={f} keep={keep} />
                                </div>
                            ) : null,
                        )}
                    </div>
                </details>
            )}
            <a className="text-brand-green font-semibold underline" href={`/agency/move/import/${data.id}/left-out.csv`}>
                Download what will be left out, with the reasons
            </a>
        </>
    );
}

function Verification({ data }: { data: NonNullable<MoveImportProps['import']> }) {
    const verified = data.summary?.verified;
    if (!verified) {
        return <p aria-live="polite">Checking every record against your files…</p>;
    }
    const lines: { label: string; d: Differences }[] = [
        { label: 'contacts', d: verified.contacts },
        { label: 'listings', d: verified.listings },
    ];
    const differences = [...verified.contacts.differences, ...verified.listings.differences];

    return (
        <div className="space-y-2" aria-live="polite">
            {lines
                .filter((l) => l.d.checked > 0)
                .map((l) => (
                    <p
                        key={l.label}
                        className={
                            l.d.matched + (l.d.merged ?? 0) === l.d.checked ? 'text-tone-green-fg font-semibold' : 'text-tone-red-fg font-semibold'
                        }
                    >
                        {n(l.d.matched)} of {n(l.d.checked - (l.d.merged ?? 0))} new {l.label} match your file exactly
                        {(l.d.merged ?? 0) > 0 && `; ${n(l.d.merged ?? 0)} joined with ones you already had`}.
                    </p>
                ))}
            {verified.notes.expected > 0 && (
                <p
                    className={
                        verified.notes.found === verified.notes.expected ? 'text-tone-green-fg font-semibold' : 'text-tone-red-fg font-semibold'
                    }
                >
                    {n(verified.notes.found)} of {n(verified.notes.expected)} notes and history records are on their contacts.
                </p>
            )}
            {differences.length > 0 && (
                <ul className="space-y-1">
                    {differences.map((d, i) => (
                        <li key={i}>
                            {d.record}, {d.field}: your file says “{d.file}”, SoldSolo has “{d.soldly}”.
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

export default function MoveImport({ vendors, request_email, import: data, team, keep, from = null }: MoveImportProps) {
    const { flash, errors } = usePage<SharedData & { flash: { status?: string | null }; errors: Record<string, string> }>().props;
    const [vendor, setVendor] = useState(data?.status === 'preview' ? data.vendor : (from ?? ''));
    const running = data?.status === 'importing' || (data?.status === 'done' && (!data.summary?.verified || data.listings?.status === 'importing'));

    useEffect(() => {
        if (!running) return;
        const timer = window.setInterval(() => router.reload({ only: ['import'] }), 2500);
        return () => window.clearInterval(timer);
    }, [running]);

    const [again, setAgain] = useState(false);
    const fresh = !data || data.status === 'failed' || again;

    return (
        <BackOfficeShell area="agency" title="Bring your data">
            <PageHeader
                title="Bring your data"
                description="Drop in what your old system exports. We recognise each file, match it, clean it and show you everything before it comes in. Nothing is guessed, and you can undo it for 7 days. Free."
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <InputError message={errors.import ?? errors.map ?? errors.agent ?? errors.kind} />
            <div className="space-y-5">
                {fresh ? (
                    <>
                        {data?.status === 'failed' && (
                            <p role="alert" className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm">
                                The last import stopped before it finished, so we took out what it had brought in. Nothing from it was kept. Please
                                try again, or contact us.
                            </p>
                        )}
                        <Screen number={1} title="Where are you coming from?" current={vendor === ''}>
                            <WhereFrom vendors={vendors} vendor={vendor} setVendor={setVendor} email={request_email} />
                        </Screen>
                        <Screen number={2} title="Drop your files here" current={vendor !== ''}>
                            <DropFiles vendor={vendor} errors={errors} />
                        </Screen>
                        <Screen number={3} title="Bring it all in" current={false}>
                            <p className="text-brand-muted">Once you’ve checked the preview, one press brings everything in.</p>
                        </Screen>
                    </>
                ) : data.status === 'preview' ? (
                    <>
                        <Screen number={1} title={`Coming from ${data.vendor_label}`} current={false}>
                            <button type="button" className={ghost} onClick={() => router.post(`/agency/move/import/${data.id}/discard`)}>
                                Start again with other files
                            </button>
                        </Screen>
                        <Screen number={2} title="Here’s what we found" current>
                            <Preview data={data} team={team} keep={keep} />
                        </Screen>
                        <Screen number={3} title="Bring it all in" current={data.preview.ready}>
                            {!data.preview.ready && <p>Answer the “Check these” items above first.</p>}
                            <button
                                type="button"
                                className={button}
                                disabled={!data.preview.ready}
                                onClick={() => router.post(`/agency/move/import/${data.id}/start`, {}, { preserveScroll: true })}
                            >
                                Bring it all in
                            </button>
                        </Screen>
                    </>
                ) : (
                    <Screen number={3} title={data.status === 'importing' ? 'Bringing it all in' : 'All in'} current>
                        <div
                            role="progressbar"
                            aria-label="Import progress"
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={data.progress}
                            className="bg-brand-line h-3 overflow-hidden rounded-full"
                        >
                            <div className="bg-brand-ink h-full" style={{ width: `${data.progress}%` }} />
                        </div>
                        {data.status === 'importing' && <p>You can leave this page; we’ll keep going.</p>}
                        {data.status === 'done' && data.summary && (
                            <>
                                <p>
                                    {n(data.summary.contacts_created)} new contacts, {n(data.summary.contacts_updated)} updated,{' '}
                                    {n(data.summary.notes)} notes.
                                    {data.listings &&
                                        (data.listings.status === 'importing'
                                            ? ' Listings and photos are still coming in.'
                                            : ` ${n((data.listings.summary?.created ?? 0) + (data.listings.summary?.updated ?? 0))} listings as drafts and ${n(data.listings.summary?.history ?? 0)} past sales and leases.`)}
                                </p>
                                <Verification data={data} />
                                {data.summary.invite_problems.length > 0 && (
                                    <ul className="text-tone-orange-fg">
                                        {data.summary.invite_problems.map((p) => (
                                            <li key={p}>{p}</li>
                                        ))}
                                    </ul>
                                )}
                                <div className="flex flex-wrap gap-2">
                                    <a className={button} href="/agency/move">
                                        Back to the move
                                    </a>
                                    <button type="button" className={ghost} onClick={() => setAgain(true)}>
                                        Bring in more files
                                    </button>
                                    <a className={ghost} href={`/agency/move/import/${data.id}/left-out.csv`}>
                                        Download what was left out
                                    </a>
                                    {data.can_undo && (
                                        <button
                                            type="button"
                                            className={ghost}
                                            onClick={() => {
                                                if (window.confirm('Take everything this import brought in back out?')) {
                                                    router.post(`/agency/move/import/${data.id}/undo`, {}, { preserveScroll: true });
                                                }
                                            }}
                                        >
                                            Undo all of it
                                        </button>
                                    )}
                                </div>
                                {data.undo_until && (
                                    <p className="text-brand-muted">You can undo until {new Date(data.undo_until).toLocaleDateString('en-AU')}.</p>
                                )}
                            </>
                        )}
                    </Screen>
                )}
            </div>
        </BackOfficeShell>
    );
}
