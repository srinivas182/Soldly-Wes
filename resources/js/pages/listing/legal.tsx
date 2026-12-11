import { Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Circle, Clock, Download, ExternalLink, FileText, Lock, ShieldCheck, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { type SaleMessageRow, SaleMessages } from '@/components/soldly/sale-messages';
import { type SaleStep, SaleSteps } from '@/components/soldly/sale-steps';
import { FraudWarning } from '@/components/soldly/sale-tracker';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export type LegalArea = 'seller' | 'agent' | 'agency';

export interface LegalItem {
    id: number;
    rule: string;
    label: string;
    about: string;
    who: string;
    when: string;
    when_label: string;
    consequence: string;
    gate: 'live' | 'signing' | null;
    document: boolean;
    kind: string;
    optional: boolean;
    link: string | null;
    source: string;
    checked: string;
    status: 'todo' | 'ordered' | 'done' | 'not_applicable';
    status_label: string;
    reason: string | null;
    problem: string | null;
    document_id: number | null;
    document_title: string | null;
    overridden: { by: string | null; at: string; reason: string | null } | null;
    can_override: boolean;
}

export interface LegalVersion {
    id: number;
    version: number;
    name: string;
    size: number;
    sha256: string;
    issued_on: string | null;
    issued_by_ai?: boolean;
    by: string | null;
    role: string;
    scanned: boolean;
    at: string | null;
}

export interface LegalDocument {
    id: number;
    kind: string;
    kind_label: string;
    title: string;
    sharing: string;
    pdf?: boolean;
    versions: LegalVersion[];
}

interface Blocking {
    rule: string;
    label: string;
    problem: string;
}

export interface LegalProps {
    area: LegalArea;
    base: string;
    listing: { id: string; address: string; state: string; status: string; live: boolean; agency: boolean; studio: string | null };
    items: LegalItem[];
    summary: { done: number; total: number; blocking_live: number; blocking_signing: number };
    blocking: { live: Blocking[]; signing: Blocking[] };
    when: Record<string, string>;
    kinds: Record<string, string>;
    documents: LegalDocument[];
    maxKb: number;
    sharingOptions: Record<string, string>;
    buyers: BuyerLink[];
    candidates: BuyerOption[];
    requests: BuyerOption[];
    sale?: LegalSale | null;
    conveyancers?: ConveyancerRow[];
    directory?: DirectoryRow[];
    buyerConveyancerHint?: string | null;
    esign?: EsignOptions;
    envelopes?: EnvelopeRow[];
    proceeds?: ProceedsData;
}

export type ProceedsInputs = {
    commission_percent: number;
    marketing_cents: number;
    conveyancing_cents: number;
    mortgage_cents: number;
    discharge_cents: number | null;
    lender_fee_cents: number;
    adjustments_cents: number;
};

export interface ProceedsData {
    inputs: ProceedsInputs;
    price_cents: number | null;
    result: {
        price_cents: number;
        lines: { label: string; cents: number }[];
        net_cents: number;
        paid_to_soldly_cents: number;
        withholding_cents: number | null;
        discharge_unknown: boolean;
    } | null;
    agency: boolean;
}

export type SignerInput = {
    role: string;
    name: string;
    email: string;
    mobile: string;
    contact_id: number | null;
};

export interface EsignOptions {
    allowed: boolean;
    upgrade: string | null;
    kinds: Record<string, string>;
    roles: Record<string, string>;
    state: string;
    defaults: SignerInput[];
}

export interface EnvelopeRow {
    id: number;
    title: string;
    kind: string;
    status: string;
    status_label: string;
    sent_at: string | null;
    completed_at: string | null;
    signed_version_id: number | null;
    signers: { name: string; role: string; signed_at: string | null; viewed_at: string | null; declined: string | null; notified: boolean }[];
}

export interface LegalSale {
    id: number;
    show_price?: boolean;
    status: string;
    status_label: string;
    active: boolean;
    advice: Record<string, string | null>;
    milestones: SaleStep[];
}

export interface ConveyancerRow {
    id: number;
    side: 'seller' | 'buyer';
    name: string;
    firm: string | null;
    email: string;
    invited_at: string | null;
    last_seen_at: string | null;
    messages: SaleMessageRow[];
}

export interface DirectoryRow {
    id: number;
    name: string;
    firm: string;
    email: string;
    phone: string | null;
    website: string | null;
    referral_note: string | null;
}

export interface BuyerOption {
    id: number;
    name: string;
    has_mobile: boolean;
}

export interface BuyerShare {
    id: number;
    title: string;
    version: number;
    given_at: string;
    opened_at: string | null;
    downloaded_at: string | null;
    acknowledged_at: string | null;
    superseded: boolean;
}

export interface BuyerLink {
    id: number;
    name: string;
    mobile: string;
    email: string | null;
    url: string | null;
    revoked: boolean;
    first_opened_at: string | null;
    shares: BuyerShare[];
}

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const pill = 'border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-3 text-sm font-medium disabled:opacity-50';

const dateText = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
const sizeText = (bytes: number) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

/** The state compliance checklist and document vault for one listing. */
export default function Legal({
    area,
    base,
    listing,
    items,
    summary,
    blocking,
    when,
    kinds,
    documents,
    maxKb,
    sharingOptions,
    buyers,
    candidates,
    requests,
    sale = null,
    conveyancers = [],
    directory = [],
    buyerConveyancerHint = null,
    esign,
    envelopes = [],
    proceeds,
}: LegalProps) {
    const { flash } = usePage<SharedData>().props;
    const groups = Object.keys(when)
        .map((key) => ({ key, label: when[key], items: items.filter((i) => i.when === key) }))
        .filter((g) => g.items.length > 0);

    return (
        <BackOfficeShell area={area} title={`Legal and documents: ${listing.address}`}>
            {listing.studio && (
                <p className="mb-2 text-sm">
                    <Link href={listing.studio} className="underline">
                        Back to the listing
                    </Link>
                </p>
            )}
            <PageHeader title="Legal and documents" description={`${listing.address} · ${listing.state} · ${listing.status}`} />

            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}

            <div className="mb-6 grid gap-4 md:grid-cols-3">
                <div className="border-brand-line rounded-2xl border bg-white p-5">
                    <p className="text-brand-muted text-sm">Checklist</p>
                    <p className="mt-1 text-2xl font-bold">
                        {summary.done} of {summary.total} done
                    </p>
                    <div
                        className="bg-brand-line mt-3 h-2 overflow-hidden rounded-full"
                        role="progressbar"
                        aria-valuemin={0}
                        aria-valuemax={summary.total}
                        aria-valuenow={summary.done}
                        aria-label="Checklist progress"
                    >
                        <div className="bg-brand-green h-full" style={{ width: `${summary.total ? (summary.done / summary.total) * 100 : 0}%` }} />
                    </div>
                </div>
                <GateCard
                    title={listing.live ? 'Advertising' : 'Before it goes live'}
                    items={blocking.live}
                    ok={listing.live ? 'Everything your state needs before advertising is here.' : 'Nothing holds this listing back from going live.'}
                    warn={
                        listing.live
                            ? `This listing is being advertised without these. ${listing.state} law needs them first.`
                            : 'Needed before this listing can go live.'
                    }
                />
                <GateCard
                    title="Before a buyer signs"
                    items={blocking.signing}
                    ok="Buyers can be sent the contract to sign."
                    warn="A contract can't be sent to a buyer for signing until each buyer has these."
                />
            </div>

            <div className="space-y-6">
                {sale && <SaleCard base={base} sale={sale} />}
                <ConveyancersCard base={base} sale={sale} conveyancers={conveyancers} directory={directory} hint={buyerConveyancerHint} />
                {proceeds && <ProceedsCard base={base} proceeds={proceeds} />}
                {esign && <SigningCard base={base} esign={esign} envelopes={envelopes} documents={documents} candidates={candidates} />}
                {groups.map((g) => (
                    <SectionCard key={g.key} title={g.label}>
                        <ul className="divide-brand-line divide-y">
                            {g.items.map((item) => (
                                <ChecklistItem key={item.id} item={item} base={base} kinds={kinds} maxKb={maxKb} />
                            ))}
                        </ul>
                    </SectionCard>
                ))}

                <Vault base={base} documents={documents} kinds={kinds} maxKb={maxKb} sharingOptions={sharingOptions} />

                <Sharing base={base} documents={documents} buyers={buyers} candidates={candidates} requests={requests} />

                <p className="text-brand-muted text-sm">
                    This checklist explains what the law in {listing.state} asks for, in plain words. It isn't legal advice: your conveyancer or
                    solicitor can prepare or check every document.
                </p>
            </div>
        </BackOfficeShell>
    );
}

function GateCard({ title, items, ok, warn }: { title: string; items: Blocking[]; ok: string; warn: string }) {
    const clear = items.length === 0;

    return (
        <div
            className={`rounded-2xl border p-5 ${clear ? 'border-brand-line bg-white' : 'bg-tone-orange-bg text-tone-orange-fg border-transparent'}`}
        >
            <p className="flex items-center gap-2 text-sm font-semibold">
                {clear ? <CheckCircle2 className="text-brand-green size-4" aria-hidden /> : <Lock className="size-4" aria-hidden />}
                {title}
            </p>
            <p className="mt-1 text-sm">{clear ? ok : warn}</p>
            {!clear && (
                <ul className="mt-2 list-disc pl-5 text-sm">
                    {items.map((b) => (
                        <li key={b.rule}>
                            {b.label}: {b.problem}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function StatusIcon({ item }: { item: LegalItem }) {
    if (item.overridden) {
        return <ShieldCheck className="text-tone-orange-fg size-5 shrink-0" aria-hidden />;
    }
    if (item.problem === null) {
        return <CheckCircle2 className="text-brand-green size-5 shrink-0" aria-hidden />;
    }
    if (item.status === 'ordered') {
        return <Clock className="text-tone-blue-fg size-5 shrink-0" aria-hidden />;
    }
    if (item.status === 'done') {
        return <AlertTriangle className="text-tone-orange-fg size-5 shrink-0" aria-hidden />;
    }

    return <Circle className="text-brand-muted size-5 shrink-0" aria-hidden />;
}

function ChecklistItem({ item, base, kinds, maxKb }: { item: LegalItem; base: string; kinds: Record<string, string>; maxKb: number }) {
    const [mode, setMode] = useState<'none' | 'upload' | 'na' | 'override'>('none');
    const upload = useForm<{ file: File | null; kind: string; issued_on: string; item: number }>({
        file: null,
        kind: item.kind,
        issued_on: '',
        item: item.id,
    });
    const na = useForm({ status: 'not_applicable', reason: '' });
    const override = useForm({ override_reason: '' });
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const headingId = `item-${item.id}`;

    const set = (status: string) => router.put(`${base}/items/${item.id}`, { status }, { preserveScroll: true });
    const submitUpload: FormEventHandler = (e) => {
        e.preventDefault();
        upload.post(`${base}/documents`, { preserveScroll: true, forceFormData: true, onSuccess: () => setMode('none') });
    };
    const submitNa: FormEventHandler = (e) => {
        e.preventDefault();
        na.put(`${base}/items/${item.id}`, { preserveScroll: true, onSuccess: () => setMode('none') });
    };
    const submitOverride: FormEventHandler = (e) => {
        e.preventDefault();
        override.post(`${base}/items/${item.id}/override`, { preserveScroll: true, onSuccess: () => setMode('none') });
    };

    return (
        <li className="py-4 first:pt-0 last:pb-0" aria-labelledby={headingId}>
            <div className="flex items-start gap-3">
                <StatusIcon item={item} />
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 id={headingId} className="font-semibold">
                            {item.label}
                        </h3>
                        <span className="bg-brand-cream rounded-full px-2 py-0.5 text-xs font-medium">{item.status_label}</span>
                        {item.gate === 'live' && (
                            <span className="bg-tone-orange-bg text-tone-orange-fg rounded-full px-2 py-0.5 text-xs">Needed to go live</span>
                        )}
                        {item.gate === 'signing' && (
                            <span className="bg-tone-blue-bg text-tone-blue-fg rounded-full px-2 py-0.5 text-xs">Needed before signing</span>
                        )}
                    </div>
                    <p className="mt-1 text-sm">{item.about}</p>
                    <dl className="text-brand-muted mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="inline font-medium">Who: </dt>
                            <dd className="inline">{item.who}</dd>
                        </div>
                        <div>
                            <dt className="inline font-medium">If it's missing: </dt>
                            <dd className="inline">{item.consequence}</dd>
                        </div>
                    </dl>
                    {item.problem && item.status === 'done' && (
                        <p className="text-tone-orange-fg mt-2 text-sm font-medium">Check this: {item.problem}.</p>
                    )}
                    {item.status === 'not_applicable' && item.reason && <p className="mt-2 text-sm">Not needed: {item.reason}</p>}
                    {item.document_title && (
                        <p className="mt-2 flex items-center gap-1.5 text-sm">
                            <FileText className="size-4" aria-hidden /> {item.document_title}
                        </p>
                    )}
                    {item.overridden && (
                        <p className="text-tone-orange-fg mt-2 text-sm">
                            Let through by {item.overridden.by ?? 'a principal'} on {dateText(item.overridden.at)}: {item.overridden.reason}
                        </p>
                    )}
                    {item.link && (
                        <a
                            href={item.link}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="text-brand-green-dark mt-2 inline-flex items-center gap-1 text-sm underline"
                        >
                            Apply online <ExternalLink className="size-3.5" aria-hidden />
                            <span className="sr-only">(opens in a new tab)</span>
                        </a>
                    )}
                    <p className="text-brand-muted mt-1 text-xs">
                        Source: {item.source}. Checked {dateText(item.checked)}.
                    </p>

                    <div className="mt-3 flex flex-wrap gap-2">
                        {item.document && (
                            <button
                                type="button"
                                className={pill}
                                onClick={() => setMode(mode === 'upload' ? 'none' : 'upload')}
                                aria-expanded={mode === 'upload'}
                            >
                                {item.document_id ? 'Upload a new version' : 'Upload'}
                            </button>
                        )}
                        {!item.document && item.status !== 'done' && (
                            <button type="button" className={pill} onClick={() => set('done')}>
                                Mark done
                            </button>
                        )}
                        {item.status === 'todo' && (
                            <button type="button" className={pill} onClick={() => set('ordered')}>
                                Ordered, waiting for it
                            </button>
                        )}
                        {item.optional && item.status !== 'not_applicable' && (
                            <button
                                type="button"
                                className={pill}
                                onClick={() => setMode(mode === 'na' ? 'none' : 'na')}
                                aria-expanded={mode === 'na'}
                            >
                                Not needed
                            </button>
                        )}
                        {item.status !== 'todo' && (
                            <button type="button" className={pill} onClick={() => set('todo')}>
                                Back to do
                            </button>
                        )}
                        {item.can_override && !item.overridden && item.problem && (
                            <button
                                type="button"
                                className={pill}
                                onClick={() => setMode(mode === 'override' ? 'none' : 'override')}
                                aria-expanded={mode === 'override'}
                            >
                                Let it through
                            </button>
                        )}
                    </div>
                    <InputError message={errors.status} className="mt-2" />

                    {mode === 'upload' && (
                        <form onSubmit={submitUpload} className="bg-brand-cream mt-3 grid gap-3 rounded-xl p-4 sm:grid-cols-3" noValidate>
                            <label className="text-sm font-medium sm:col-span-3">
                                File (PDF, Word, JPEG or PNG, up to {Math.round(maxKb / 1024)} MB)
                                <input
                                    type="file"
                                    accept=".pdf,.docx,.jpg,.jpeg,.png"
                                    className={field}
                                    onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                                />
                            </label>
                            <label className="text-sm font-medium">
                                Kind
                                <select className={field} value={upload.data.kind} onChange={(e) => upload.setData('kind', e.target.value)}>
                                    {Object.entries(kinds).map(([k, l]) => (
                                        <option key={k} value={k}>
                                            {l}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="text-sm font-medium">
                                Date issued (optional)
                                <input
                                    type="date"
                                    className={field}
                                    value={upload.data.issued_on}
                                    onChange={(e) => upload.setData('issued_on', e.target.value)}
                                />
                            </label>
                            <div className="flex items-end">
                                <button
                                    type="submit"
                                    disabled={upload.processing || !upload.data.file}
                                    className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-50"
                                >
                                    Save to the vault
                                </button>
                            </div>
                            <InputError message={upload.errors.file ?? upload.errors.issued_on} className="sm:col-span-3" />
                        </form>
                    )}

                    {mode === 'na' && (
                        <form onSubmit={submitNa} className="bg-brand-cream mt-3 space-y-2 rounded-xl p-4" noValidate>
                            <label className="block text-sm font-medium">
                                Why isn't it needed?
                                <input
                                    className={field}
                                    value={na.data.reason}
                                    onChange={(e) => na.setData('reason', e.target.value)}
                                    placeholder="For example: no pool"
                                />
                            </label>
                            <InputError message={na.errors.reason ?? na.errors.status} />
                            <button
                                type="submit"
                                disabled={na.processing}
                                className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                            >
                                Save
                            </button>
                        </form>
                    )}

                    {mode === 'override' && (
                        <form onSubmit={submitOverride} className="bg-tone-orange-bg mt-3 space-y-2 rounded-xl p-4" noValidate>
                            <label className="block text-sm font-medium">
                                Why can this listing go ahead without it? This is recorded in the audit log.
                                <textarea
                                    className={field}
                                    rows={2}
                                    value={override.data.override_reason}
                                    onChange={(e) => override.setData('override_reason', e.target.value)}
                                />
                            </label>
                            <InputError message={override.errors.override_reason ?? (override.errors as Record<string, string>).override} />
                            <button
                                type="submit"
                                disabled={override.processing}
                                className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                            >
                                Let it through
                            </button>
                        </form>
                    )}
                </div>
            </div>
        </li>
    );
}

function Vault({
    base,
    documents,
    kinds,
    maxKb,
    sharingOptions,
}: {
    base: string;
    documents: LegalDocument[];
    kinds: Record<string, string>;
    maxKb: number;
    sharingOptions: Record<string, string>;
}) {
    const add = useForm<{ file: File | null; kind: string; title: string; issued_on: string }>({
        file: null,
        kind: 'other',
        title: '',
        issued_on: '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        add.post(`${base}/documents`, { preserveScroll: true, forceFormData: true, onSuccess: () => add.reset() });
    };

    return (
        <SectionCard title="Document vault">
            <p className="text-brand-muted mb-4 text-sm">
                Stored encrypted in Sydney. Every upload is kept as a new version, with a fingerprint (SHA-256) that proves which copy anyone
                received.
            </p>
            {documents.length === 0 ? (
                <p className="text-sm">No documents yet. Upload them from the checklist above, or add others here.</p>
            ) : (
                <ul className="space-y-3">
                    {documents.map((d) => (
                        <li key={d.id} className="border-brand-line rounded-xl border p-4">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p className="font-semibold">{d.title}</p>
                                    <p className="text-brand-muted text-sm">{d.kind_label}</p>
                                    <label className="mt-2 block text-sm font-medium">
                                        Who can have it
                                        <select
                                            className={field}
                                            value={d.sharing}
                                            onChange={(e) =>
                                                router.put(`${base}/documents/${d.id}/sharing`, { sharing: e.target.value }, { preserveScroll: true })
                                            }
                                        >
                                            {Object.entries(sharingOptions).map(([k, l]) => (
                                                <option key={k} value={k}>
                                                    {l}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                </div>
                                <button
                                    type="button"
                                    className={pill}
                                    onClick={() => {
                                        if (window.confirm(`Remove ${d.title} from the vault? Earlier copies stay in the sale record.`)) {
                                            router.delete(`${base}/documents/${d.id}`, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    <Trash2 className="size-4" aria-hidden /> Remove <span className="sr-only">{d.title}</span>
                                </button>
                            </div>
                            <ol className="mt-2 space-y-1 text-sm">
                                {d.versions.map((v) => (
                                    <li key={v.id} className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <a
                                            href={`${base}/versions/${v.id}`}
                                            className="text-brand-green-dark inline-flex items-center gap-1 font-medium underline"
                                        >
                                            <Download className="size-3.5" aria-hidden /> Version {v.version}{' '}
                                            <span className="sr-only">of {d.title}</span>
                                        </a>
                                        <span>{v.name}</span>
                                        <span className="text-brand-muted">
                                            {sizeText(v.size)} · {v.by ?? v.role} · {dateText(v.at)}
                                            {v.issued_on ? ` · issued ${dateText(v.issued_on)}` : ''}
                                            {v.issued_by_ai ? ' (read by AI: check it)' : ''}
                                            {v.scanned ? ' · virus checked' : ''}
                                        </span>
                                        <IssuedDate base={base} version={v} />
                                        <code className="text-brand-muted text-xs" title="SHA-256 fingerprint">
                                            {v.sha256.slice(0, 12)}…
                                        </code>
                                    </li>
                                ))}
                            </ol>
                        </li>
                    ))}
                </ul>
            )}

            <form onSubmit={submit} className="border-brand-line mt-4 grid gap-3 border-t pt-4 sm:grid-cols-2" noValidate>
                <p className="font-medium sm:col-span-2">Add another document</p>
                <label className="text-sm font-medium sm:col-span-2">
                    File (up to {Math.round(maxKb / 1024)} MB)
                    <input
                        type="file"
                        accept=".pdf,.docx,.jpg,.jpeg,.png"
                        className={field}
                        onChange={(e) => add.setData('file', e.target.files?.[0] ?? null)}
                    />
                </label>
                <label className="text-sm font-medium">
                    Kind
                    <select className={field} value={add.data.kind} onChange={(e) => add.setData('kind', e.target.value)}>
                        {Object.entries(kinds).map(([k, l]) => (
                            <option key={k} value={k}>
                                {l}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-sm font-medium">
                    Title (optional)
                    <input className={field} value={add.data.title} onChange={(e) => add.setData('title', e.target.value)} />
                </label>
                <InputError message={add.errors.file ?? add.errors.kind} className="sm:col-span-2" />
                <div className="sm:col-span-2">
                    <button
                        type="submit"
                        disabled={add.processing || !add.data.file}
                        className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-50"
                    >
                        Add to the vault
                    </button>
                </div>
            </form>
        </SectionCard>
    );
}

function Sharing({
    base,
    documents,
    buyers,
    candidates,
    requests,
}: {
    base: string;
    documents: LegalDocument[];
    buyers: BuyerLink[];
    candidates: BuyerOption[];
    requests: BuyerOption[];
}) {
    const form = useForm<{ contact_id: string; documents: number[] }>({ contact_id: '', documents: [] });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`${base}/share`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const shareable = documents.filter((d) => d.versions.length > 0);
    const step = (at: string | null, label: string) => (at ? `${label} ${dateText(at)}` : null);

    return (
        <SectionCard title="Shared with buyers">
            <p className="text-brand-muted mb-4 text-sm">
                Each buyer gets a private link, opened with a code to their mobile. You can see what they received, opened and confirmed, and download
                a disclosure record as proof.
            </p>

            {requests.length > 0 && (
                <div className="bg-tone-blue-bg text-tone-blue-fg mb-4 rounded-xl p-4 text-sm" role="note">
                    <p className="font-semibold">Asked for the documents</p>
                    <ul className="mt-1 flex flex-wrap gap-2">
                        {requests.map((r) => (
                            <li key={r.id}>
                                <button
                                    type="button"
                                    className={pill}
                                    disabled={!r.has_mobile}
                                    onClick={() =>
                                        form.setData({
                                            contact_id: String(r.id),
                                            documents: shareable.filter((d) => d.sharing !== 'private').map((d) => d.id),
                                        })
                                    }
                                >
                                    {r.name}
                                    {r.has_mobile ? '' : ' (no mobile)'}
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {shareable.length > 0 && candidates.length > 0 && (
                <form onSubmit={submit} className="bg-brand-cream mb-5 grid gap-3 rounded-xl p-4" noValidate>
                    <label className="text-sm font-medium">
                        Buyer
                        <select className={field} value={form.data.contact_id} onChange={(e) => form.setData('contact_id', e.target.value)}>
                            <option value="">Choose a buyer</option>
                            {candidates.map((c) => (
                                <option key={c.id} value={c.id} disabled={!c.has_mobile}>
                                    {c.name}
                                    {c.has_mobile ? '' : ' (no mobile number)'}
                                </option>
                            ))}
                        </select>
                    </label>
                    <fieldset>
                        <legend className="text-sm font-medium">Documents</legend>
                        <div className="mt-1 flex flex-wrap gap-x-5 gap-y-2">
                            {shareable.map((d) => (
                                <label key={d.id} className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="size-4"
                                        checked={form.data.documents.includes(d.id)}
                                        onChange={(e) =>
                                            form.setData(
                                                'documents',
                                                e.target.checked ? [...form.data.documents, d.id] : form.data.documents.filter((x) => x !== d.id),
                                            )
                                        }
                                    />
                                    {d.title}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    <InputError message={form.errors.contact_id ?? form.errors.documents ?? (form.errors as Record<string, string>).contact} />
                    <div>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                        >
                            Share and email their link
                        </button>
                    </div>
                </form>
            )}

            {buyers.length === 0 ? (
                <p className="text-sm">Nothing shared yet.</p>
            ) : (
                <ul className="space-y-3">
                    {buyers.map((b) => (
                        <li key={b.id} className="border-brand-line rounded-xl border p-4">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p className="font-semibold">
                                        {b.name} {b.revoked && <span className="text-brand-muted text-sm">(link stopped)</span>}
                                    </p>
                                    <p className="text-brand-muted text-sm">
                                        Mobile {b.mobile}
                                        {b.first_opened_at ? ` · first opened ${dateText(b.first_opened_at)}` : ' · not opened yet'}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <a href={`${base}/links/${b.id}/record.pdf`} className={pill}>
                                        <Download className="size-4" aria-hidden /> Disclosure record <span className="sr-only">for {b.name}</span>
                                    </a>
                                    {!b.revoked && (
                                        <>
                                            <button
                                                type="button"
                                                className={pill}
                                                onClick={() => router.post(`${base}/links/${b.id}/resend`, {}, { preserveScroll: true })}
                                            >
                                                Send link again <span className="sr-only">to {b.name}</span>
                                            </button>
                                            <button
                                                type="button"
                                                className={pill}
                                                onClick={() => {
                                                    if (window.confirm(`Stop ${b.name}'s link? Their record is kept.`)) {
                                                        router.delete(`${base}/links/${b.id}`, { preserveScroll: true });
                                                    }
                                                }}
                                            >
                                                Stop link <span className="sr-only">for {b.name}</span>
                                            </button>
                                        </>
                                    )}
                                </div>
                            </div>
                            <ul className="mt-2 space-y-1 text-sm">
                                {b.shares.map((s) => (
                                    <li key={s.id} className={s.superseded ? 'text-brand-muted line-through' : ''}>
                                        <span className="font-medium">
                                            {s.title} v{s.version}
                                        </span>
                                        {': '}
                                        {[
                                            step(s.given_at, 'given'),
                                            step(s.opened_at, 'opened'),
                                            step(s.downloaded_at, 'downloaded'),
                                            step(s.acknowledged_at, 'confirmed'),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                        {!s.acknowledged_at && !s.superseded && <span className="text-tone-orange-fg"> · not confirmed yet</span>}
                                    </li>
                                ))}
                            </ul>
                        </li>
                    ))}
                </ul>
            )}
        </SectionCard>
    );
}

function SaleCard({ base, sale }: { base: string; sale: LegalSale }) {
    return (
        <SectionCard title={`Sale: ${sale.status_label}`}>
            <div className="grid gap-6 md:grid-cols-2">
                <div>
                    <dl className="grid gap-y-2 text-sm">
                        {Object.entries(sale.advice)
                            .filter(([, v]) => v)
                            .map(([k, v]) => (
                                <div key={k}>
                                    <dt className="text-brand-muted">{k}</dt>
                                    <dd className="font-medium">{v}</dd>
                                </div>
                            ))}
                    </dl>
                    <div className="mt-3 flex flex-wrap gap-2">
                        <a href={`${base}/sale/advice.pdf`} className={pill}>
                            <Download className="size-4" aria-hidden /> Sale advice (PDF)
                        </a>
                        <a href={`${base}/sale/record.zip`} className={pill}>
                            <Download className="size-4" aria-hidden /> Whole sale record (zip)
                        </a>
                    </div>
                    <label className="mt-3 flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={sale.show_price ?? false}
                            onChange={(e) => router.put(`${base}/sale/show-price`, { show: e.target.checked }, { preserveScroll: true })}
                        />
                        Show the sold price on SoldSolo and the portals once it's unconditional
                    </label>
                </div>
                <div>
                    <h3 className="mb-2 font-semibold">Steps to settlement</h3>
                    <SaleSteps steps={sale.milestones} base={sale.active ? `${base}/sale/milestones` : undefined} />
                </div>
            </div>
            <div className="mt-4">
                <FraudWarning />
            </div>
        </SectionCard>
    );
}

function ConveyancersCard({
    base,
    sale,
    conveyancers,
    directory,
    hint,
}: {
    base: string;
    sale: LegalSale | null;
    conveyancers: ConveyancerRow[];
    directory: DirectoryRow[];
    hint: string | null;
}) {
    const [adding, setAdding] = useState<'seller' | 'buyer' | null>(null);
    const form = useForm({ side: 'seller', name: '', firm: '', email: '', mobile: '', licence: '', note: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`${base}/conveyancers`, { preserveScroll: true, onSuccess: () => setAdding(null) });
    };
    const start = (side: 'seller' | 'buyer', preset: Partial<typeof form.data> = {}) => {
        form.setData({ side, name: '', firm: '', email: '', mobile: '', licence: '', note: '', ...preset });
        setAdding(side);
    };
    const sides: ('seller' | 'buyer')[] = sale?.active ? ['seller', 'buyer'] : ['seller'];

    return (
        <SectionCard title="Conveyancers">
            <p className="text-brand-muted mb-4 text-sm">
                Each conveyancer gets a private link (with an emailed code) to the sale advice, the documents and the steps to settlement. They can
                upload straight to your vault.
            </p>
            <div className="space-y-4">
                {sides.map((side) => {
                    const row = conveyancers.find((c) => c.side === side);
                    const title =
                        side === 'seller' ? (sale ? 'Your conveyancer' : 'Your conveyancer (to prepare the contract)') : "The buyer's conveyancer";

                    return (
                        <div key={side} className="border-brand-line rounded-xl border p-4">
                            <p className="font-semibold">{title}</p>
                            {row ? (
                                <>
                                    <p className="text-sm">
                                        {row.name}
                                        {row.firm ? `, ${row.firm}` : ''} · {row.email}
                                    </p>
                                    <p className="text-brand-muted text-sm">
                                        {row.last_seen_at
                                            ? `Last opened ${dateText(row.last_seen_at)}`
                                            : row.invited_at
                                              ? `Invited ${dateText(row.invited_at)}, not opened yet`
                                              : ''}
                                    </p>
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            className={pill}
                                            onClick={() => router.post(`${base}/conveyancers/${row.id}/resend`, {}, { preserveScroll: true })}
                                        >
                                            Send link again
                                        </button>
                                        <button type="button" className={pill} onClick={() => start(side)}>
                                            Change
                                        </button>
                                        <button
                                            type="button"
                                            className={pill}
                                            onClick={() => {
                                                if (window.confirm(`Remove ${row.name}? Their link will stop working.`)) {
                                                    router.delete(`${base}/conveyancers/${row.id}`, { preserveScroll: true });
                                                }
                                            }}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                    <div className="mt-3">
                                        <SaleMessages
                                            messages={row.messages}
                                            action={`${base}/conveyancers/${row.id}/messages`}
                                            label={`Message ${row.name}`}
                                        />
                                    </div>
                                </>
                            ) : (
                                <>
                                    {side === 'buyer' && hint && <p className="text-brand-muted text-sm">The buyer named {hint} in their offer.</p>}
                                    <button type="button" className={`${pill} mt-2`} onClick={() => start(side)}>
                                        Add {side === 'seller' ? 'your' : "the buyer's"} conveyancer
                                    </button>
                                </>
                            )}
                        </div>
                    );
                })}
            </div>

            {adding && (
                <form onSubmit={submit} className="bg-brand-cream mt-4 grid gap-3 rounded-xl p-4 sm:grid-cols-2" noValidate>
                    <p className="font-medium sm:col-span-2">
                        {adding === 'seller' ? 'Your conveyancer or solicitor' : "The buyer's conveyancer or solicitor"}
                    </p>
                    {adding === 'seller' && directory.length > 0 && (
                        <div className="text-sm sm:col-span-2">
                            <p className="font-medium">Don't have one? Conveyancers who cover your state:</p>
                            <ul className="mt-1 space-y-1">
                                {directory.map((d) => (
                                    <li key={d.id}>
                                        <button
                                            type="button"
                                            className="text-brand-green-dark font-medium underline"
                                            onClick={() =>
                                                form.setData({ ...form.data, name: d.name, firm: d.firm, email: d.email, mobile: d.phone ?? '' })
                                            }
                                        >
                                            {d.firm}
                                        </button>
                                        {d.referral_note ? (
                                            <span className="text-brand-muted"> · SoldSolo receives a referral fee: {d.referral_note}</span>
                                        ) : (
                                            ''
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    {(
                        [
                            ['name', 'Name'],
                            ['firm', 'Firm'],
                            ['email', 'Email'],
                            ['mobile', 'Mobile'],
                            ['licence', 'Licence or practising certificate number'],
                        ] as const
                    ).map(([key, label]) => (
                        <label key={key} className="text-sm font-medium">
                            {label}
                            <input className={field} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
                            <InputError message={form.errors[key]} />
                        </label>
                    ))}
                    {adding === 'seller' && !sale && (
                        <label className="text-sm font-medium sm:col-span-2">
                            Note (optional)
                            <textarea
                                className={field}
                                rows={2}
                                value={form.data.note}
                                onChange={(e) => form.setData('note', e.target.value)}
                                placeholder="For example: please prepare the contract and disclosure by Friday"
                            />
                        </label>
                    )}
                    <InputError message={(form.errors as Record<string, string>).side} className="sm:col-span-2" />
                    <div className="flex gap-2 sm:col-span-2">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                        >
                            Email them a link
                        </button>
                        <button type="button" className="px-3 text-sm underline" onClick={() => setAdding(null)}>
                            Cancel
                        </button>
                    </div>
                </form>
            )}
        </SectionCard>
    );
}

function SigningCard({
    base,
    esign,
    envelopes,
    documents,
    candidates,
}: {
    base: string;
    esign: EsignOptions;
    envelopes: EnvelopeRow[];
    documents: LegalDocument[];
    candidates: BuyerOption[];
}) {
    const pdfs = documents.filter((d) => d.pdf);
    const blank: SignerInput = { role: 'buyer', name: '', email: '', mobile: '', contact_id: null };
    const form = useForm<{ document_id: string; kind: string; initial_pages: boolean; signers: SignerInput[] }>({
        document_id: pdfs[0] ? String(pdfs[0].id) : '',
        kind: esign.state === 'WA' ? 'offer_acceptance' : 'contract',
        initial_pages: true,
        signers: esign.defaults.length > 0 ? esign.defaults : [blank],
    });
    const [voiding, setVoiding] = useState<number | null>(null);
    const voidForm = useForm({ reason: '' });
    const errors = form.errors as Record<string, string>;
    const setSigner = (i: number, patch: Partial<SignerInput>) =>
        form.setData(
            'signers',
            form.data.signers.map((s, j) => (j === i ? { ...s, ...patch } : s)),
        );
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`${base}/envelopes`, { preserveScroll: true });
    };

    return (
        <SectionCard title="Signing">
            {envelopes.length > 0 && (
                <ul className="mb-5 space-y-3">
                    {envelopes.map((env) => (
                        <li key={env.id} className="border-brand-line rounded-xl border p-4 text-sm">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <p className="font-semibold">
                                    {env.title}{' '}
                                    <span className="text-brand-muted font-normal">
                                        · {env.kind} · {env.status_label}
                                    </span>
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {env.signed_version_id && (
                                        <a href={`${base}/versions/${env.signed_version_id}`} className={pill}>
                                            <Download className="size-4" aria-hidden /> Signed copy
                                        </a>
                                    )}
                                    {env.status === 'sent' && (
                                        <button
                                            type="button"
                                            className={pill}
                                            onClick={() => setVoiding(voiding === env.id ? null : env.id)}
                                            aria-expanded={voiding === env.id}
                                        >
                                            Cancel signing
                                        </button>
                                    )}
                                </div>
                            </div>
                            <ol className="mt-2 space-y-1">
                                {env.signers.map((s, i) => (
                                    <li key={i}>
                                        {i + 1}. {s.name} ({s.role.toLowerCase()}):{' '}
                                        {s.signed_at
                                            ? `signed ${dateText(s.signed_at)}`
                                            : s.declined
                                              ? `declined: ${s.declined}`
                                              : s.viewed_at
                                                ? `opened ${dateText(s.viewed_at)}, not signed yet`
                                                : s.notified
                                                  ? 'asked to sign, not opened yet'
                                                  : 'waiting for their turn'}
                                    </li>
                                ))}
                            </ol>
                            {voiding === env.id && (
                                <form
                                    className="mt-3 grid gap-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        voidForm.post(`${base}/envelopes/${env.id}/void`, {
                                            preserveScroll: true,
                                            onSuccess: () => setVoiding(null),
                                        });
                                    }}
                                    noValidate
                                >
                                    <label className="font-medium">
                                        Why? Signers are told.
                                        <input
                                            className={field}
                                            value={voidForm.data.reason}
                                            onChange={(e) => voidForm.setData('reason', e.target.value)}
                                        />
                                    </label>
                                    <InputError message={voidForm.errors.reason ?? (voidForm.errors as Record<string, string>).envelope} />
                                    <div>
                                        <button type="submit" className="bg-brand-ink min-h-10 rounded-full px-4 font-semibold text-white">
                                            Cancel signing
                                        </button>
                                    </div>
                                </form>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {!esign.allowed ? (
                <p className="text-sm">
                    Electronic signing comes with the Plus and Assisted packages
                    {esign.upgrade ? (
                        <>
                            , or{' '}
                            <a href={esign.upgrade} className="text-brand-green-dark font-medium underline">
                                add it for this sale
                            </a>
                        </>
                    ) : null}
                    .
                </p>
            ) : pdfs.length === 0 ? (
                <p className="text-sm">Upload the document as a PDF to send it for signing.</p>
            ) : (
                <form onSubmit={submit} className="bg-brand-cream grid gap-3 rounded-xl p-4" noValidate>
                    <p className="font-medium">Send a document for signing</p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="text-sm font-medium">
                            Document
                            <select className={field} value={form.data.document_id} onChange={(e) => form.setData('document_id', e.target.value)}>
                                {pdfs.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.title}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-sm font-medium">
                            What it is
                            <select className={field} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                                {Object.entries(esign.kinds)
                                    .filter(([k]) => k !== 'offer_acceptance' || esign.state === 'WA')
                                    .map(([k, l]) => (
                                        <option key={k} value={k}>
                                            {l}
                                        </option>
                                    ))}
                            </select>
                        </label>
                    </div>
                    <fieldset className="grid gap-3">
                        <legend className="text-sm font-medium">Signers, in order</legend>
                        {form.data.signers.map((s, i) => (
                            <div key={i} className="border-brand-line grid gap-2 rounded-xl border bg-white p-3 sm:grid-cols-5">
                                <label className="text-sm">
                                    Role
                                    <select className={field} value={s.role} onChange={(e) => setSigner(i, { role: e.target.value })}>
                                        {Object.entries(esign.roles).map(([k, l]) => (
                                            <option key={k} value={k}>
                                                {l}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                {s.role === 'buyer' && (
                                    <label className="text-sm">
                                        Buyer
                                        <select
                                            className={field}
                                            value={s.contact_id ?? ''}
                                            onChange={(e) => {
                                                const c = candidates.find((x) => String(x.id) === e.target.value);
                                                setSigner(i, { contact_id: c ? c.id : null, name: c ? c.name : s.name });
                                            }}
                                        >
                                            <option value="">Choose</option>
                                            {candidates.map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                )}
                                {(['name', 'email', 'mobile'] as const).map((k) => (
                                    <label key={k} className="text-sm capitalize">
                                        {k}
                                        <input className={field} value={s[k]} onChange={(e) => setSigner(i, { [k]: e.target.value })} />
                                        <InputError message={errors[`signers.${i}.${k}`]} />
                                    </label>
                                ))}
                                <InputError message={errors[`signers.${i}.contact_id`]} className="sm:col-span-5" />
                                {form.data.signers.length > 1 && (
                                    <button
                                        type="button"
                                        className="text-left text-sm underline"
                                        onClick={() =>
                                            form.setData(
                                                'signers',
                                                form.data.signers.filter((_, j) => j !== i),
                                            )
                                        }
                                    >
                                        Remove signer {i + 1}
                                    </button>
                                )}
                            </div>
                        ))}
                        {form.data.signers.length < 8 && (
                            <button
                                type="button"
                                className={pill}
                                onClick={() => form.setData('signers', [...form.data.signers, { ...blank, role: 'other' }])}
                            >
                                Add a signer
                            </button>
                        )}
                    </fieldset>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.initial_pages}
                            onChange={(e) => form.setData('initial_pages', e.target.checked)}
                        />
                        Add everyone's initials to every page
                    </label>
                    <p className="text-brand-muted text-sm">
                        SoldSolo adds a signature page and a signing certificate, and seals the finished PDF. Deeds, transfers and anything that needs
                        a witness can't be signed here: your conveyancer handles those.
                    </p>
                    <InputError message={errors.esign ?? errors.document ?? errors.kind ?? errors.signers} />
                    <div>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                        >
                            Send for signing
                        </button>
                    </div>
                </form>
            )}
        </SectionCard>
    );
}

const dollars = (cents: number) => `${cents < 0 ? '−' : ''}$${Math.abs(Math.round(cents / 100)).toLocaleString('en-AU')}`;

function ProceedsCard({ base, proceeds }: { base: string; proceeds: ProceedsData }) {
    const toDollars = (c: number | null) => (c === null ? '' : String(Math.round(c / 100)));
    const form = useForm({
        commission_percent: String(proceeds.inputs.commission_percent || ''),
        marketing: toDollars(proceeds.inputs.marketing_cents),
        conveyancing: toDollars(proceeds.inputs.conveyancing_cents),
        mortgage: toDollars(proceeds.inputs.mortgage_cents),
        discharge: toDollars(proceeds.inputs.discharge_cents),
        lender_fee: toDollars(proceeds.inputs.lender_fee_cents),
        adjustments: toDollars(proceeds.inputs.adjustments_cents),
    });
    const cents = (v: string) => (v.trim() === '' ? null : Math.round(Number(v) * 100));
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            commission_percent: d.commission_percent === '' ? 0 : Number(d.commission_percent),
            marketing_cents: cents(d.marketing) ?? 0,
            conveyancing_cents: cents(d.conveyancing) ?? 0,
            mortgage_cents: cents(d.mortgage) ?? 0,
            discharge_cents: cents(d.discharge),
            lender_fee_cents: cents(d.lender_fee) ?? 0,
            adjustments_cents: cents(d.adjustments) ?? 0,
        }));
        form.put(`${base}/proceeds`, { preserveScroll: true });
    };
    const r = proceeds.result;
    const fields: [keyof typeof form.data, string][] = [
        ...(proceeds.agency ? ([['commission_percent', 'Agent commission (% incl. GST)']] as [keyof typeof form.data, string][]) : []),
        ['marketing', 'Marketing ($)'],
        ['conveyancing', 'Conveyancing ($, your quote)'],
        ['mortgage', 'Mortgage to pay out ($)'],
        ['discharge', 'Registering the discharge ($)'],
        ['lender_fee', "Lender's discharge fee ($)"],
        ['adjustments', 'Rates and water adjustments ($, + or −)'],
    ];

    return (
        <SectionCard title="What you'll receive">
            <div className="grid gap-6 md:grid-cols-2">
                <div>
                    {r ? (
                        <>
                            <dl className="space-y-1 text-sm">
                                <div className="flex justify-between">
                                    <dt>Price</dt>
                                    <dd className="font-medium">{dollars(r.price_cents)}</dd>
                                </div>
                                {r.lines.map((l) => (
                                    <div key={l.label} className="flex justify-between">
                                        <dt>{l.label}</dt>
                                        <dd>{dollars(l.cents)}</dd>
                                    </div>
                                ))}
                                <div className="border-brand-line flex justify-between border-t pt-1 text-base font-semibold">
                                    <dt>About</dt>
                                    <dd>{dollars(r.net_cents)}</dd>
                                </div>
                            </dl>
                            {r.paid_to_soldly_cents > 0 && (
                                <p className="text-brand-muted mt-2 text-sm">Already paid to SoldSolo: {dollars(r.paid_to_soldly_cents)}.</p>
                            )}
                            {r.discharge_unknown && (
                                <p className="text-brand-muted mt-2 text-sm">Ask your conveyancer for your state's discharge registration fee.</p>
                            )}
                            {r.withholding_cents !== null && (
                                <p className="bg-tone-orange-bg text-tone-orange-fg mt-3 rounded-xl p-3 text-sm">
                                    No ATO clearance certificate is recorded. Without one, the buyer must keep back {dollars(r.withholding_cents)}{' '}
                                    (15%) at settlement, and you only get it back after your tax return.
                                </p>
                            )}
                        </>
                    ) : (
                        <p className="text-sm">Add an asking price to see an estimate.</p>
                    )}
                    <p className="text-brand-muted mt-3 text-xs">
                        An estimate from the figures you enter, not tax or legal advice. Capital gains tax may apply; ask your accountant. Each offer
                        in the offers room shows what it would leave you.
                    </p>
                </div>
                <form onSubmit={submit} className="grid gap-2" noValidate>
                    {fields.map(([key, label]) => (
                        <label key={key} className="text-sm font-medium">
                            {label}
                            <input className={field} inputMode="decimal" value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
                        </label>
                    ))}
                    <div>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                        >
                            Update the estimate
                        </button>
                    </div>
                </form>
            </div>
        </SectionCard>
    );
}

function IssuedDate({ base, version }: { base: string; version: LegalVersion }) {
    const [open, setOpen] = useState(false);
    const [value, setValue] = useState(version.issued_on ?? '');

    return open ? (
        <span className="inline-flex items-center gap-1">
            <label className="sr-only" htmlFor={`issued-${version.id}`}>
                Issue date for version {version.version}
            </label>
            <input
                id={`issued-${version.id}`}
                type="date"
                className="border-brand-line rounded-lg border px-2 py-1 text-sm"
                value={value}
                onChange={(e) => setValue(e.target.value)}
            />
            <button
                type="button"
                className="text-sm font-medium underline"
                onClick={() =>
                    router.put(
                        `${base}/versions/${version.id}/issued`,
                        { issued_on: value },
                        { preserveScroll: true, onSuccess: () => setOpen(false) },
                    )
                }
            >
                Save
            </button>
        </span>
    ) : (
        <button type="button" className="text-sm underline" onClick={() => setOpen(true)}>
            {version.issued_on ? 'Correct the date' : 'Add the issue date'}
            <span className="sr-only">: version {version.version}</span>
        </button>
    );
}
