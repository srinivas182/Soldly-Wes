import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { plural } from '@/lib/plural';
import { type SharedData } from '@/types';

export interface ContactRow {
    id: number;
    name: string;
    email: string | null;
    mobile: string | null;
    kind: string;
    marketing: boolean;
    opted_out: boolean;
}

export interface ContactImportPreview {
    id: number;
    source: string;
    columns: Record<string, string | null>;
    fields: string[];
    headers: string[];
    counts: { new: number; merge: number; skip: number; marketing: number };
    total: number;
    rows: {
        row: number;
        name: string | null;
        email: string | null;
        mobile: string | null;
        kind: string;
        marketing: boolean;
        action: string;
        reason: string | null;
    }[];
}

interface ContactsProps {
    filters: { q: string; kind: string; agent?: string };
    kinds: Record<string, string>;
    team?: { id: number; name: string }[];
    sharing?: { value: string; options: Record<string, string>; can_change: boolean };
    contacts: { data: ContactRow[]; total: number; next: string | null; prev: string | null };
    preview: ContactImportPreview | null;
    history: { id: number; source: string; status: string; summary: Record<string, number> | null; at: string; can_undo: boolean }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

const fieldLabel: Record<string, string> = {
    name: 'Full name',
    first_name: 'First name',
    last_name: 'Last name',
    email: 'Email',
    mobile: 'Mobile',
    kind: 'Type (buyer, vendor)',
    marketing: 'Agreed to marketing',
    notes: 'Notes',
    phone: 'Other phone',
    address: 'Address',
    tags: 'Categories or tags',
    agent: 'Their agent (name or email)',
    created: 'Date added',
};
const actionLabel: Record<string, string> = { new: 'New contact', merge: 'Merged with a contact you have', skip: 'Skipped' };

/** The agency's contacts, with import from another CRM and export. */
export default function Contacts({ filters, kinds, contacts, preview, history, team = [], sharing }: ContactsProps) {
    const { flash } = usePage<SharedData>().props;
    const [q, setQ] = useState(filters.q);
    const upload = useForm<{ file: File | null }>({ file: null });
    const [columns, setColumns] = useState<Record<string, string | null>>(preview?.columns ?? {});

    const search: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/agency/contacts', { ...filters, q }, { preserveState: true });
    };
    const check: FormEventHandler = (e) => {
        e.preventDefault();
        upload.post('/agency/contact-imports', { forceFormData: true, preserveScroll: true });
    };

    return (
        <BackOfficeShell area="agency" title="Contacts">
            <PageHeader
                title="Contacts"
                description={`${plural(contacts.total, 'person', 'people')}: buyers, vendors and others. Marketing goes only to those who agreed.`}
                actions={
                    <Link
                        href="/agency/plans"
                        className="border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium"
                    >
                        Follow-up plans
                    </Link>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {sharing && (
                <div className="mb-5">
                    <SectionCard title="Who sees which contacts">
                        <p className="mb-2 text-sm">
                            Contacts belong to the agency, and principals see them all. Agents can mark their own contacts private.
                        </p>
                        <div className="grid gap-2" role="radiogroup" aria-label="Who sees which contacts">
                            {Object.entries(sharing.options).map(([key, label]) => (
                                <label key={key} className="flex items-start gap-2 text-sm">
                                    <input
                                        type="radio"
                                        name="sharing"
                                        className="mt-1"
                                        checked={sharing.value === key}
                                        disabled={!sharing.can_change}
                                        onChange={() => router.put('/agency/contacts-sharing', { sharing: key }, { preserveScroll: true })}
                                    />
                                    {label}
                                </label>
                            ))}
                        </div>
                        {!sharing.can_change && <p className="text-brand-muted mt-2 text-xs">Only a principal can change this.</p>}
                    </SectionCard>
                </div>
            )}
            <div className="grid gap-5 xl:grid-cols-[1.5fr_1fr]">
                <SectionCard title="Everyone">
                    <form onSubmit={search} className="flex flex-wrap items-end gap-2">
                        <label className="min-w-48 flex-1 text-sm font-medium">
                            Search
                            <input className={field} value={q} onChange={(e) => setQ(e.target.value)} placeholder="Name, email or mobile" />
                        </label>
                        <label className="text-sm font-medium">
                            Type
                            <select
                                className={field}
                                value={filters.kind}
                                onChange={(e) => router.get('/agency/contacts', { ...filters, kind: e.target.value }, { preserveState: true })}
                            >
                                <option value="">All</option>
                                {Object.entries(kinds).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {team.length > 0 && (
                            <label className="text-sm font-medium">
                                Agent
                                <select
                                    className={field}
                                    value={filters.agent ?? ''}
                                    onChange={(e) => router.get('/agency/contacts', { ...filters, agent: e.target.value }, { preserveState: true })}
                                >
                                    <option value="">Everyone</option>
                                    <option value="none">Nobody yet</option>
                                    {team.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <a href="/agency/contacts/export" className={ghost}>
                            <Download className="mr-1.5 size-4" aria-hidden /> Export
                        </a>
                    </form>
                    {contacts.data.length === 0 ? (
                        <p className="text-brand-muted mt-4 text-sm">
                            No contacts yet. Buyers are added when they enquire, or import them from your old CRM.
                        </p>
                    ) : (
                        <ul className="divide-brand-line mt-4 divide-y">
                            {contacts.data.map((c) => (
                                <li key={c.id} className="py-2.5">
                                    <Link href={`/agency/contacts/${c.id}`} className="flex flex-wrap items-center justify-between gap-2">
                                        <span>
                                            <span className="block font-semibold">{c.name}</span>
                                            <span className="text-brand-muted text-sm">{[c.email, c.mobile].filter(Boolean).join(' · ')}</span>
                                        </span>
                                        <span className="flex gap-1 text-xs">
                                            <span className="bg-tone-gray-bg text-tone-gray-fg rounded-full px-2 py-0.5">
                                                {kinds[c.kind] ?? c.kind}
                                            </span>
                                            {c.marketing && (
                                                <span className="bg-tone-green-bg text-tone-green-fg rounded-full px-2 py-0.5">Marketing</span>
                                            )}
                                            {c.opted_out && (
                                                <span className="bg-tone-red-bg text-tone-red-fg rounded-full px-2 py-0.5">Opted out</span>
                                            )}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="mt-3 flex gap-2">
                        {contacts.prev && (
                            <Link href={contacts.prev} className={ghost}>
                                Previous
                            </Link>
                        )}
                        {contacts.next && (
                            <Link href={contacts.next} className={ghost}>
                                Next
                            </Link>
                        )}
                    </div>
                </SectionCard>

                <SectionCard title="Import contacts">
                    {!preview ? (
                        <form onSubmit={check} className="grid gap-3">
                            <p className="text-sm">
                                Export your contacts from your CRM as a CSV file (the first row must have the column names). We match the columns,
                                merge anyone you already have, and show you what will happen first.
                            </p>
                            <label className="text-sm font-medium">
                                CSV file
                                <input
                                    type="file"
                                    accept=".csv,text/csv"
                                    className={field}
                                    onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                />
                                <InputError message={upload.errors.file} />
                            </label>
                            <div>
                                <button type="submit" className={button} disabled={upload.processing || !upload.data.file}>
                                    Check the file
                                </button>
                            </div>
                        </form>
                    ) : (
                        <div className="grid gap-3 text-sm">
                            <p>
                                <span className="font-medium break-all">{preview.source}</span>: {preview.counts.new} new, {preview.counts.merge}{' '}
                                merged, {preview.counts.skip} skipped of {preview.total}. {preview.counts.marketing} agreed to marketing in your old
                                CRM. Nothing has changed yet.
                            </p>
                            <fieldset className="grid gap-2 sm:grid-cols-2">
                                <legend className="mb-1 font-medium">Columns</legend>
                                {preview.fields.map((f) => (
                                    <label key={f} className="text-xs font-medium">
                                        {fieldLabel[f] ?? f}
                                        <select
                                            className={field}
                                            value={columns[f] ?? ''}
                                            onChange={(e) => setColumns((c) => ({ ...c, [f]: e.target.value === '' ? null : e.target.value }))}
                                        >
                                            <option value="">Not in the file</option>
                                            {preview.headers.map((h) => (
                                                <option key={h} value={h}>
                                                    {h}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                ))}
                            </fieldset>
                            <div>
                                <button
                                    type="button"
                                    className={ghost}
                                    onClick={() => router.put(`/agency/contact-imports/${preview.id}/columns`, { columns }, { preserveScroll: true })}
                                >
                                    Check again with these columns
                                </button>
                            </div>
                            <ul className="divide-brand-line max-h-72 divide-y overflow-y-auto">
                                {preview.rows.map((r) => (
                                    <li key={r.row} className="py-1.5">
                                        <span className="font-medium">{r.name ?? r.email ?? `Row ${r.row}`}</span>{' '}
                                        <span className="text-brand-muted">
                                            {[r.email, r.mobile].filter(Boolean).join(' · ')} · {actionLabel[r.action] ?? r.action}
                                            {r.reason && ` (${r.reason})`}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <div className="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    className={button}
                                    onClick={() => router.post(`/agency/contact-imports/${preview.id}/run`, {}, { preserveScroll: true })}
                                >
                                    Import {preview.counts.new + preview.counts.merge} contacts
                                </button>
                                <button
                                    type="button"
                                    className={ghost}
                                    onClick={() => router.delete(`/agency/contact-imports/${preview.id}`, { preserveScroll: true })}
                                >
                                    Start again
                                </button>
                            </div>
                        </div>
                    )}
                    {history.length > 0 && (
                        <ul className="divide-brand-line mt-4 divide-y text-sm">
                            {history.map((h) => (
                                <li key={h.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span>
                                        <span className="block break-all">{h.source}</span>
                                        <span className="text-brand-muted">
                                            {h.status === 'undone' ? 'Undone' : `${h.summary?.created ?? 0} new, ${h.summary?.updated ?? 0} merged`}
                                        </span>
                                    </span>
                                    {h.can_undo && (
                                        <button
                                            type="button"
                                            className={ghost}
                                            onClick={() =>
                                                window.confirm('Undo this import?') &&
                                                router.post(`/agency/contact-imports/${h.id}/undo`, {}, { preserveScroll: true })
                                            }
                                        >
                                            Undo
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
