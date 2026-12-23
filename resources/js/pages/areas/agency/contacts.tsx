import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Download, Mail, Phone, Upload, X } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import {
    buttonPrimary,
    DetailCard,
    FilterTabs,
    Initials,
    button as outline,
    PageNote,
    Pill,
    Toolbar,
    type PillTone,
} from '@/components/soldly/workspace';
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
    agent?: string | null;
    last_at?: string | null;
    added?: string | null;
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
    kind_counts?: Record<string, number>;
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

const kindTone: Record<string, PillTone> = { vendor: 'seller', buyer: 'buyer' };

/**
 * The agency's contacts, with import from another CRM and export. Redesigned (Sprint 55.4, owner, 23 Dec 2026):
 * type tabs with counts, a table with who looks after each person and when they were last in touch, a side
 * panel for the chosen person, import on demand, and the sharing setting at the foot of the page.
 */
export default function Contacts({ filters, kinds, contacts, preview, history, team = [], sharing, kind_counts = {} }: ContactsProps) {
    const { flash } = usePage<SharedData>().props;
    const [q, setQ] = useState(filters.q);
    const upload = useForm<{ file: File | null }>({ file: null });
    const [columns, setColumns] = useState<Record<string, string | null>>(preview?.columns ?? {});
    const [importing, setImporting] = useState(Boolean(preview));
    const [chosen, setChosen] = useState<number | null>(null);
    const person = contacts.data.find((c) => c.id === chosen) ?? null;
    const go = (params: Record<string, string>) => router.get('/agency/contacts', { ...filters, ...params }, { preserveState: true });
    const total = Object.values(kind_counts).reduce((a, b) => a + Number(b), 0);

    const search: FormEventHandler = (e) => {
        e.preventDefault();
        go({ q });
    };
    const check: FormEventHandler = (e) => {
        e.preventDefault();
        upload.post('/agency/contact-imports', { forceFormData: true, preserveScroll: true });
    };

    return (
        <BackOfficeShell area="agency" title="Contacts">
            <PageHeader
                title="Contacts"
                description={`${plural(contacts.total, 'person', 'people')}: buyers, sellers and others. Marketing goes only to those who agreed.`}
                actions={
                    <>
                        <Link href="/agency/plans" className={outline}>
                            Follow-up plans
                        </Link>
                        <button type="button" className={outline} aria-expanded={importing} onClick={() => setImporting(!importing)}>
                            <Upload className="size-4" aria-hidden /> Import
                        </button>
                        <a href="/agency/contacts/export" className={outline}>
                            <Download className="size-4" aria-hidden /> Export
                        </a>
                    </>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            {importing && <div className="mb-5">{importPanel()}</div>}
            <Toolbar
                end={
                    <form onSubmit={search} className="flex flex-wrap items-center gap-2">
                        <label className="text-sm">
                            <span className="sr-only">Search</span>
                            <input
                                className="border-brand-line min-h-9 w-64 rounded-xl border bg-white px-3 text-sm"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder="Search name, email or mobile"
                            />
                        </label>
                        {team.length > 0 && (
                            <label className="text-sm">
                                <span className="sr-only">Agent</span>
                                <select
                                    className="border-brand-line min-h-9 rounded-xl border bg-white px-2.5 text-sm"
                                    value={filters.agent ?? ''}
                                    onChange={(e) => go({ agent: e.target.value })}
                                >
                                    <option value="">Agent: everyone</option>
                                    <option value="none">Agent: nobody yet</option>
                                    {team.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            Agent: {t.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                    </form>
                }
            >
                <FilterTabs<string>
                    label="Type"
                    value={filters.kind}
                    onChange={(kind) => go({ kind })}
                    tabs={[
                        { key: '', label: 'All', count: total || contacts.total },
                        ...Object.entries(kinds).map(([k, v]) => ({
                            key: k,
                            label: k === 'vendor' ? 'Sellers' : `${v}s`,
                            count: Number(kind_counts[k] ?? 0),
                        })),
                    ]}
                />
            </Toolbar>

            <div className={`grid items-start gap-4 ${person ? 'xl:grid-cols-[minmax(0,1fr)_360px]' : ''}`}>
                <div className="border-brand-line relative min-w-0 overflow-x-auto rounded-2xl border bg-white">
                    {contacts.data.length === 0 ? (
                        <p className="text-brand-muted p-6 text-sm">
                            No contacts here. Buyers are added when they enquire, or import them from your old CRM.
                        </p>
                    ) : (
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="text-brand-muted text-xs">
                                    <th className="px-4 py-2.5 font-medium">Name</th>
                                    <th className="font-medium">Type</th>
                                    <th className="font-medium">Looked after by</th>
                                    <th className="font-medium">Last in touch</th>
                                    <th className="font-medium">Marketing</th>
                                </tr>
                            </thead>
                            <tbody>
                                {contacts.data.map((c) => (
                                    <tr
                                        key={c.id}
                                        className={`border-brand-line hover:bg-brand-cream cursor-pointer border-t ${chosen === c.id ? 'bg-brand-cream' : ''}`}
                                        onClick={() => setChosen(c.id)}
                                    >
                                        <td className="px-4 py-2.5">
                                            <span className="flex items-center gap-3">
                                                <Initials name={c.name} />
                                                <span className="min-w-0">
                                                    <Link
                                                        href={`/agency/contacts/${c.id}`}
                                                        className="font-semibold hover:underline"
                                                        onClick={(e) => {
                                                            if (!(e.metaKey || e.ctrlKey)) {
                                                                e.preventDefault();
                                                                setChosen(c.id);
                                                            }
                                                        }}
                                                    >
                                                        {c.name}
                                                    </Link>
                                                    <span className="text-brand-muted block truncate text-xs">
                                                        {[c.email, c.mobile].filter(Boolean).join(' · ')}
                                                    </span>
                                                </span>
                                            </span>
                                        </td>
                                        <td>
                                            <Pill tone={kindTone[c.kind] ?? 'grey'}>
                                                {c.kind === 'vendor' ? 'Seller' : (kinds[c.kind] ?? c.kind)}
                                            </Pill>
                                        </td>
                                        <td>{c.agent ?? <span className="text-brand-muted">Nobody yet</span>}</td>
                                        <td>{c.last_at ?? <span className="text-brand-muted">Added {c.added}</span>}</td>
                                        <td>
                                            {c.opted_out ? (
                                                <Pill tone="red">Opted out</Pill>
                                            ) : c.marketing ? (
                                                <Pill tone="green">Agreed</Pill>
                                            ) : (
                                                <span className="text-brand-muted">Not asked</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                    {(contacts.prev || contacts.next) && (
                        <div className="border-brand-line flex gap-2 border-t p-3">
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
                    )}
                </div>
                {person && (
                    <DetailCard label={`Contact: ${person.name}`}>
                        <div className="flex items-start justify-between gap-2">
                            <div className="flex min-w-0 items-center gap-3">
                                <Initials name={person.name} size="lg" />
                                <div className="min-w-0">
                                    <h2 className="text-lg font-bold">{person.name}</h2>
                                    <Pill tone={kindTone[person.kind] ?? 'grey'}>
                                        {person.kind === 'vendor' ? 'Seller' : (kinds[person.kind] ?? person.kind)}
                                    </Pill>
                                </div>
                            </div>
                            <button type="button" onClick={() => setChosen(null)} className="text-brand-muted p-1" aria-label="Close">
                                <X className="size-5" aria-hidden />
                            </button>
                        </div>
                        <dl className="mt-4 grid gap-2 text-sm">
                            <div>
                                <dt className="text-brand-muted text-xs">Mobile</dt>
                                <dd>{person.mobile ?? 'Not given'}</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted text-xs">Email</dt>
                                <dd className="[overflow-wrap:anywhere]">{person.email ?? 'Not given'}</dd>
                            </div>
                            <div>
                                <dt className="text-brand-muted text-xs">Looked after by</dt>
                                <dd>{person.agent ?? 'Nobody yet'}</dd>
                            </div>
                        </dl>
                        <div className="mt-4 flex flex-wrap gap-2">
                            {person.mobile && (
                                <a href={`tel:${person.mobile.replace(/\s/g, '')}`} className={buttonPrimary}>
                                    <Phone className="size-4" aria-hidden /> Call
                                </a>
                            )}
                            {person.email && (
                                <a href={`mailto:${person.email}`} className={outline}>
                                    <Mail className="size-4" aria-hidden /> Email
                                </a>
                            )}
                            <Link href={`/agency/contacts/${person.id}`} className={outline}>
                                Open full page
                            </Link>
                            <Link href={`/agency/pipeline?contact=${person.id}`} className={outline}>
                                Make a seller prospect
                            </Link>
                        </div>
                    </DetailCard>
                )}
            </div>

            {sharing && (
                <PageNote>
                    <span className="block font-semibold">Who sees which contacts</span>
                    <span className="mt-1 block">
                        Contacts belong to the agency, and principals see them all. Agents can mark their own contacts private.
                    </span>
                    <span className="mt-2 flex flex-wrap gap-4" role="radiogroup" aria-label="Who sees which contacts">
                        {Object.entries(sharing.options).map(([key, label]) => (
                            <label key={key} className="flex items-center gap-2 text-sm">
                                <input
                                    type="radio"
                                    name="sharing"
                                    checked={sharing.value === key}
                                    disabled={!sharing.can_change}
                                    onChange={() => router.put('/agency/contacts-sharing', { sharing: key }, { preserveScroll: true })}
                                />
                                {label}
                            </label>
                        ))}
                    </span>
                    {!sharing.can_change && <span className="mt-1 block">Only a principal can change this.</span>}
                </PageNote>
            )}
        </BackOfficeShell>
    );

    function importPanel() {
        return (
            <SectionCard title="Import contacts">
                {!preview ? (
                    <form onSubmit={check} className="grid gap-3">
                        <p className="text-sm">
                            Export your contacts from your CRM as a CSV file (the first row must have the column names). We match the columns, merge
                            anyone you already have, and show you what will happen first.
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
                            <span className="font-medium break-all">{preview.source}</span>: {preview.counts.new} new, {preview.counts.merge} merged,{' '}
                            {preview.counts.skip} skipped of {preview.total}. {preview.counts.marketing} agreed to marketing in your old CRM. Nothing
                            has changed yet.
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
        );
    }
}
