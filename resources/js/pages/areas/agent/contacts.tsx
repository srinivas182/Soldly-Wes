import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { type CallListPerson } from '@/components/soldly/call-list';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { TagsInput } from '@/components/soldly/tags-input';
import { buttonPrimary, FilterTabs, Initials, button as outline, PageNote, Pill } from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface AgentContactRow {
    id: number;
    name: string;
    email: string | null;
    mobile: string | null;
    mobile_e164: string | null;
    kind: string;
    tags: string[];
    private: boolean;
}

export interface AgentContactsProps {
    filters: { q: string; tag: string; scope: 'mine' | 'team' };
    sharing: 'team' | 'own';
    export?: 'waiting' | 'approved' | null;
    kinds: Record<string, string>;
    tags: string[];
    contacts: { data: AgentContactRow[]; total: number; next: string | null; prev: string | null };
    card_reader: boolean;
    import: { id: number; source: string; counts: { new: number; merge: number; skip: number; marketing: number }; total: number } | null;
    call_list: CallListPerson[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

type AddForm = {
    name: string;
    mobile: string;
    email: string;
    phone: string;
    address: string;
    kind: string;
    tags: string[];
    notes: string;
    private: boolean;
    marketing: boolean;
    confirm_marketing: boolean;
};

/** The agent's contacts: quick add (or scan a card), phone contacts import, and who to call today (Sprint 33.1). */
export default function AgentContacts({
    filters,
    sharing,
    kinds,
    tags,
    contacts,
    card_reader,
    import: pending,
    call_list,
    export: exportStatus = null,
}: AgentContactsProps) {
    const { flash } = usePage<SharedData>().props;
    const [q, setQ] = useState(filters.q);
    const [panel, setPanel] = useState<'add' | 'import' | null>(null);
    const [adding, setAdding] = useState(false);
    const [reading, setReading] = useState(false);
    const [cardError, setCardError] = useState<string | null>(null);
    const add = useForm<AddForm>({
        name: '',
        mobile: '',
        email: '',
        phone: '',
        address: '',
        kind: 'buyer',
        tags: [],
        notes: '',
        private: false,
        marketing: false,
        confirm_marketing: false,
    });
    const upload = useForm<{ file: File | null }>({ file: null });
    const go = (params: Partial<AgentContactsProps['filters']>) =>
        router.get('/agent/contacts', { ...filters, ...params }, { preserveState: true, preserveScroll: true, replace: true });

    const save: FormEventHandler = (e) => {
        e.preventDefault();
        add.post('/agent/contacts');
    };

    const readCard = async (file: File | undefined) => {
        if (!file) return;
        setReading(true);
        setCardError(null);
        const body = new FormData();
        body.append('card', file);
        try {
            const response = await fetch('/agent/contacts/card', {
                method: 'POST',
                body,
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok) {
                const errors = (json.errors ?? {}) as Record<string, string[]>;
                throw new Error(Object.values(errors)[0]?.[0] ?? 'We couldn’t read that card.');
            }
            add.setData((d) => ({
                ...d,
                name: json.name ?? d.name,
                mobile: json.mobile ?? d.mobile,
                email: json.email ?? d.email,
                phone: json.phone ?? d.phone,
                address: json.address ?? d.address,
                notes: [json.title, json.company].filter(Boolean).join(', ') || d.notes,
            }));
            setAdding(true);
        } catch (e) {
            setCardError(e instanceof Error ? e.message : 'We couldn’t read that card.');
        } finally {
            setReading(false);
        }
    };

    return (
        <BackOfficeShell area="agent" title="Contacts">
            <PageHeader
                title="Contacts"
                description={
                    sharing === 'team'
                        ? 'The people you look after, and the team’s shared contacts. Mark someone private and only you and your principal see them.'
                        : 'The people you look after. Your principal sees them too.'
                }
                actions={
                    <>
                        <Link href="/agent/call-list" className={outline}>
                            Who to call{call_list.length > 0 ? ` (${call_list.length})` : ''}
                        </Link>
                        <Link href="/agent/plans" className={outline}>
                            Follow-up plans
                        </Link>
                        <button
                            type="button"
                            className={outline}
                            aria-expanded={panel === 'import'}
                            onClick={() => setPanel(panel === 'import' ? null : 'import')}
                        >
                            Import
                        </button>
                        <button
                            type="button"
                            className={buttonPrimary}
                            aria-expanded={panel === 'add'}
                            onClick={() => {
                                setPanel(panel === 'add' ? null : 'add');
                                setAdding(true);
                            }}
                        >
                            + Add a contact
                        </button>
                    </>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}

            <div className="grid gap-5">
                <div className="grid content-start gap-5">
                    <div className="grid gap-3">
                        <form
                            className="flex flex-wrap items-center gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                go({ q });
                            }}
                        >
                            {sharing === 'team' && (
                                <FilterTabs<'mine' | 'team'>
                                    label="Whose contacts"
                                    value={filters.scope === 'team' ? 'team' : 'mine'}
                                    onChange={(scope) => go({ scope })}
                                    tabs={[
                                        { key: 'mine', label: 'Mine' },
                                        { key: 'team', label: 'Whole team' },
                                    ]}
                                />
                            )}
                            <label className="min-w-48 flex-1 text-sm">
                                <span className="sr-only">Search contacts</span>
                                <input
                                    type="search"
                                    className="border-brand-line min-h-9 w-full rounded-xl border bg-white px-3 text-sm"
                                    placeholder="Search name, email, mobile or address"
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                />
                            </label>
                            <button type="submit" className={outline}>
                                Search
                            </button>
                        </form>
                        {tags.length > 0 && (
                            <div className="flex flex-wrap gap-1.5" role="group" aria-label="Filter by tag">
                                {tags.map((t) => (
                                    <button
                                        key={t}
                                        type="button"
                                        aria-pressed={filters.tag === t}
                                        className={`rounded-full border px-2.5 py-1 text-xs ${filters.tag === t ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`}
                                        onClick={() => go({ tag: filters.tag === t ? '' : t })}
                                    >
                                        {t}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    <SectionCard title={`${contacts.total} ${contacts.total === 1 ? 'contact' : 'contacts'}`}>
                        {contacts.data.length === 0 ? (
                            <p className="text-sm">No contacts here yet. Add someone, scan a card, or bring your phone contacts across.</p>
                        ) : (
                            <ul className="divide-brand-line -mx-2 divide-y text-sm">
                                {contacts.data.map((c) => (
                                    <li key={c.id} className="flex items-center justify-between gap-3 px-2 py-2.5">
                                        <span className="flex min-w-0 items-center gap-3">
                                            <Initials name={c.name} />
                                            <span className="min-w-0">
                                                <Link href={`/agent/contacts/${c.id}`} className="font-semibold hover:underline">
                                                    {c.name}
                                                </Link>{' '}
                                                <Pill tone={c.kind === 'vendor' ? 'seller' : c.kind === 'buyer' ? 'buyer' : 'grey'}>
                                                    {c.kind === 'vendor' ? 'Seller' : (kinds[c.kind] ?? c.kind)}
                                                </Pill>
                                                {c.private && <span className="text-brand-muted ml-2 text-xs">Private</span>}
                                                <span className="text-brand-muted block truncate text-xs">
                                                    {[c.mobile, c.email].filter(Boolean).join(' · ')}
                                                    {c.tags.length > 0 && ` · ${c.tags.join(', ')}`}
                                                </span>
                                            </span>
                                        </span>
                                        {c.mobile_e164 && (
                                            <a className={outline} href={`tel:${c.mobile_e164}`} aria-label={`Call ${c.name}`}>
                                                Call
                                            </a>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {(contacts.prev || contacts.next) && (
                            <div className="mt-3 flex gap-2">
                                {contacts.prev && (
                                    <Link href={contacts.prev} className={ghost} preserveScroll>
                                        Previous
                                    </Link>
                                )}
                                {contacts.next && (
                                    <Link href={contacts.next} className={ghost} preserveScroll>
                                        Next
                                    </Link>
                                )}
                            </div>
                        )}
                    </SectionCard>
                </div>

                <div className="order-first grid content-start gap-5 empty:hidden">
                    {panel === 'add' && (
                        <SectionCard title="Add someone">
                            <div className="grid gap-3">
                                <div className="flex flex-wrap gap-2">
                                    <button type="button" className={button} onClick={() => setAdding((a) => !a)} aria-expanded={adding}>
                                        {adding ? 'Close' : 'Add a contact'}
                                    </button>
                                    {card_reader && (
                                        <label className={`${ghost} cursor-pointer`}>
                                            {reading ? 'Reading the card…' : 'Scan a business card'}
                                            <input
                                                type="file"
                                                accept="image/*"
                                                capture="environment"
                                                className="sr-only"
                                                onChange={(e) => void readCard(e.target.files?.[0])}
                                            />
                                        </label>
                                    )}
                                </div>
                                {cardError && (
                                    <p role="alert" className="text-sm text-red-700">
                                        {cardError}
                                    </p>
                                )}
                                {adding && (
                                    <form onSubmit={save} className="grid gap-3">
                                        <label className="text-sm font-medium">
                                            Name
                                            <input className={field} value={add.data.name} onChange={(e) => add.setData('name', e.target.value)} />
                                        </label>
                                        <label className="text-sm font-medium">
                                            Mobile
                                            <input
                                                type="tel"
                                                className={field}
                                                value={add.data.mobile}
                                                onChange={(e) => add.setData('mobile', e.target.value)}
                                            />
                                            <InputError message={add.errors.mobile} />
                                        </label>
                                        <label className="text-sm font-medium">
                                            Email
                                            <input
                                                type="email"
                                                className={field}
                                                value={add.data.email}
                                                onChange={(e) => add.setData('email', e.target.value)}
                                            />
                                            <InputError message={add.errors.email} />
                                        </label>
                                        <label className="text-sm font-medium">
                                            Type
                                            <select className={field} value={add.data.kind} onChange={(e) => add.setData('kind', e.target.value)}>
                                                {Object.entries(kinds).map(([k, v]) => (
                                                    <option key={k} value={k}>
                                                        {v}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label className="text-sm font-medium" htmlFor="add-tags">
                                            Tags
                                        </label>
                                        <TagsInput id="add-tags" className={field} value={add.data.tags} onChange={(t) => add.setData('tags', t)} />
                                        <label className="text-sm font-medium">
                                            Address
                                            <input
                                                className={field}
                                                value={add.data.address}
                                                onChange={(e) => add.setData('address', e.target.value)}
                                            />
                                        </label>
                                        <label className="text-sm font-medium">
                                            Note
                                            <textarea
                                                rows={2}
                                                className={field}
                                                value={add.data.notes}
                                                onChange={(e) => add.setData('notes', e.target.value)}
                                            />
                                        </label>
                                        {sharing === 'team' && (
                                            <label className="flex items-start gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    className="mt-1"
                                                    checked={add.data.private}
                                                    onChange={(e) => add.setData('private', e.target.checked)}
                                                />
                                                Private (only you and your principal see them)
                                            </label>
                                        )}
                                        <label className="flex items-start gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                className="mt-1"
                                                checked={add.data.marketing}
                                                onChange={(e) => add.setData('marketing', e.target.checked)}
                                            />
                                            They agreed to receive marketing from us
                                        </label>
                                        {add.data.marketing && (
                                            <label className="flex items-start gap-2 pl-6 text-sm">
                                                <input
                                                    type="checkbox"
                                                    className="mt-1"
                                                    checked={add.data.confirm_marketing}
                                                    onChange={(e) => add.setData('confirm_marketing', e.target.checked)}
                                                />
                                                I confirm they told me so
                                            </label>
                                        )}
                                        <InputError message={add.errors.confirm_marketing} />
                                        <div>
                                            <button type="submit" className={button} disabled={add.processing}>
                                                Save contact
                                            </button>
                                        </div>
                                    </form>
                                )}
                            </div>
                        </SectionCard>
                    )}

                    {(panel === 'import' || pending) && (
                        <SectionCard title="Bring contacts across">
                            {pending ? (
                                <div className="grid gap-3 text-sm">
                                    <p>
                                        <span className="font-medium break-all">{pending.source}</span>: {pending.counts.new} new,{' '}
                                        {pending.counts.merge} already in your contacts (details are added), {pending.counts.skip} skipped of{' '}
                                        {pending.total}. Nothing has changed yet.
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() => router.post(`/agent/contacts/import/${pending.id}/run`, {}, { preserveScroll: true })}
                                        >
                                            Import {pending.counts.new + pending.counts.merge} contacts
                                        </button>
                                        <button
                                            type="button"
                                            className={ghost}
                                            onClick={() => router.delete(`/agent/contacts/import/${pending.id}`, { preserveScroll: true })}
                                        >
                                            Start again
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <form
                                    className="grid gap-3"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        upload.post('/agent/contacts/import', { forceFormData: true, preserveScroll: true });
                                    }}
                                >
                                    <p className="text-sm">
                                        Export your phone’s contacts (a .vcf file) or a spreadsheet (.csv) and upload it. You check what will happen
                                        first; the contacts become yours. People without marketing consent are kept, but not marketed to.
                                    </p>
                                    <label className="text-sm font-medium">
                                        Contacts file
                                        <input
                                            type="file"
                                            accept=".vcf,.csv,text/vcard,text/csv"
                                            className={field}
                                            onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                        />
                                        <InputError message={upload.errors.file} />
                                    </label>
                                    <div>
                                        <button type="submit" className={ghost} disabled={!upload.data.file || upload.processing}>
                                            Check the file
                                        </button>
                                    </div>
                                </form>
                            )}
                        </SectionCard>
                    )}
                </div>
            </div>
            <PageNote>
                {exportStatus === 'approved' ? (
                    <a href="/agent/contacts-export" className="underline">
                        Download my private contacts
                    </a>
                ) : (
                    <button
                        type="button"
                        disabled={exportStatus === 'waiting'}
                        onClick={() => router.post('/agent/contacts-export', {}, { preserveScroll: true })}
                        className="underline disabled:no-underline"
                    >
                        {exportStatus === 'waiting'
                            ? 'You asked for a copy of your private contacts.'
                            : 'Ask your principal for a copy of your private contacts'}
                    </button>
                )}
            </PageNote>
        </BackOfficeShell>
    );
}
