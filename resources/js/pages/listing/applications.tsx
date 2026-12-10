import { router, useForm } from '@inertiajs/react';
import { CheckCircle2, Circle } from 'lucide-react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Details {
    name?: string;
    email?: string;
    mobile?: string;
    current_address?: string;
    adults?: { name: string; email?: string }[];
    children?: number | string;
    pets?: { type: string; details?: string }[];
    employment?: { employer: string; role?: string; since?: string; contact?: string }[];
    income_per_week?: number | string;
    other_income?: string;
    history?: { address: string; from?: string; to?: string; reference_name?: string; reference_contact?: string }[];
    about?: string;
}

export interface ApplicationRow {
    id: number;
    status: 'submitted' | 'shortlisted' | 'approved' | 'declined' | 'withdrawn';
    label: string;
    decided_at: string | null;
    decision_message: string | null;
    references: number;
    handoffs: { provider: string; status: string; error: string | null }[];
    details: Details;
    move_in_on: string | null;
    lease_months: number | null;
    rent_per_week: number | null;
    message: string | null;
    id_verified: boolean;
    submitted_at: string | null;
    income_ratio: number | null;
    documents: { id: number; label: string; name: string; deleted: boolean }[];
}

interface Props {
    area: 'seller' | 'agent' | 'agency';
    listing: { id: string; address: string; rent_per_week: number | null };
    applications: ApplicationRow[];
    agency?: boolean;
    providers?: { key: string; name: string; available: boolean }[];
}

const button = 'border-brand-line min-h-10 rounded-full border bg-white px-4 text-sm font-semibold';

/** Approve with a message, or decline (the note stays private). */
function Decide({ base, row }: { base: string; row: ApplicationRow }) {
    const [mode, setMode] = useState<'approve' | 'decline' | null>(null);
    const approve = useForm<{ message: string; off_market: boolean; decline_others: boolean }>({
        message: '',
        off_market: true,
        decline_others: false,
    });
    const decline = useForm({ note: '' });

    return (
        <div className="mt-3 grid gap-2">
            <div className="flex flex-wrap gap-2">
                <button
                    type="button"
                    className={button}
                    onClick={() => router.post(`${base}/${row.id}/shortlist`, { on: row.status !== 'shortlisted' }, { preserveScroll: true })}
                >
                    {row.status === 'shortlisted' ? 'Take off the shortlist' : 'Shortlist'}
                </button>
                <button
                    type="button"
                    className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                    onClick={() => setMode(mode === 'approve' ? null : 'approve')}
                >
                    Approve
                </button>
                <button type="button" className={button} onClick={() => setMode(mode === 'decline' ? null : 'decline')}>
                    Decline
                </button>
            </div>
            {mode === 'approve' && (
                <form
                    className="grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        approve.post(`${base}/${row.id}/approve`, { preserveScroll: true });
                    }}
                >
                    <label className="text-sm font-medium">
                        Message to {row.details.name}
                        <textarea
                            rows={3}
                            className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2 font-normal"
                            placeholder="For example: when to sign the lease and how to pay the bond"
                            value={approve.data.message}
                            onChange={(e) => approve.setData('message', e.target.value)}
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={approve.data.off_market} onChange={(e) => approve.setData('off_market', e.target.checked)} />{' '}
                        Mark the home as leased (it comes off the portals)
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={approve.data.decline_others}
                            onChange={(e) => approve.setData('decline_others', e.target.checked)}
                        />{' '}
                        Let the other applicants know, kindly and without reasons
                    </label>
                    <button
                        type="submit"
                        disabled={approve.processing}
                        className="bg-brand-ink min-h-10 w-fit rounded-full px-4 text-sm font-semibold text-white"
                    >
                        Approve {row.details.name}
                    </button>
                </form>
            )}
            {mode === 'decline' && (
                <form
                    className="grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        decline.post(`${base}/${row.id}/decline`, { preserveScroll: true });
                    }}
                >
                    <label className="text-sm font-medium">
                        Note for your records (optional, never shown to them)
                        <textarea
                            rows={2}
                            className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2 font-normal"
                            value={decline.data.note}
                            onChange={(e) => decline.setData('note', e.target.value)}
                        />
                    </label>
                    <p className="text-brand-muted text-sm">They'll get a kind message saying another applicant was chosen.</p>
                    <button type="submit" disabled={decline.processing} className={`${button} w-fit`}>
                        Decline
                    </button>
                </form>
            )}
        </div>
    );
}

/** Side by side: the open applications on the shortlist (or all of them, if none are shortlisted). */
function Compare({ rows }: { rows: ApplicationRow[] }) {
    const people = (r: ApplicationRow) => (r.details.adults?.length ?? 0) + Number(r.details.children ?? 0);
    const lines: [string, (r: ApplicationRow) => string][] = [
        ['Income against rent', (r) => (r.income_ratio !== null ? `${r.income_ratio}×` : '-')],
        ['ID', (r) => (r.id_verified ? 'Verified' : 'Not verified')],
        ['References', (r) => String(r.references)],
        ['People', (r) => String(people(r))],
        ['Pets', (r) => String(r.details.pets?.length ?? 0)],
        ['Move in', (r) => date(r.move_in_on) ?? '-'],
        ['Lease', (r) => (r.lease_months ? `${r.lease_months} months` : '-')],
        ['Rent offered', (r) => (r.rent_per_week !== null ? `$${r.rent_per_week}` : '-')],
        ['Documents', (r) => String(r.documents.length)],
    ];

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[520px] text-left text-sm">
                <thead>
                    <tr>
                        <th scope="col" className="py-2 pr-4">
                            <span className="sr-only">Compare</span>
                        </th>
                        {rows.map((r) => (
                            <th key={r.id} scope="col" className="py-2 pr-4 font-semibold">
                                {r.details.name}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {lines.map(([label, value]) => (
                        <tr key={label} className="border-brand-line border-t">
                            <th scope="row" className="text-brand-muted py-2 pr-4 font-normal">
                                {label}
                            </th>
                            {rows.map((r) => (
                                <td key={r.id} className="py-2 pr-4">
                                    {value(r)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** After approval: send it to the agency's property management software, or download the summary. */
function Handoff({ base, row, providers }: { base: string; row: ApplicationRow; providers: NonNullable<Props['providers']> }) {
    return (
        <div className="bg-brand-cream mt-3 grid gap-2 rounded-xl p-3 text-sm">
            <p className="font-medium">Hand the tenancy to property management</p>
            <div className="flex flex-wrap gap-2">
                {providers.map((p) => {
                    const h = row.handoffs.find((x) => x.provider === p.key);
                    return h?.status === 'sent' ? (
                        <span key={p.key} className="inline-flex items-center gap-1">
                            <CheckCircle2 className="text-brand-green size-4" aria-hidden /> Sent to {p.name}
                        </span>
                    ) : (
                        <button
                            key={p.key}
                            type="button"
                            disabled={!p.available}
                            onClick={() => router.post(`${base}/${row.id}/handoff`, { provider: p.key }, { preserveScroll: true })}
                            className={`${button} disabled:opacity-50`}
                        >
                            {p.available ? `Send to ${p.name}` : `${p.name}: available soon`}
                        </button>
                    );
                })}
                <a href={`${base}/${row.id}/tenancy.csv`} className={`${button} inline-flex items-center`}>
                    Download the tenancy summary
                </a>
            </div>
            {row.handoffs
                .filter((h) => h.status === 'failed')
                .map((h) => (
                    <p key={h.provider} className="text-tone-red-fg">
                        {h.error}
                    </p>
                ))}
        </div>
    );
}

const date = (iso: string | null | undefined) =>
    iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' }) : null;

/** Applications for a rental home (Sprint 17.3). */
export default function Applications({ area, listing, applications, agency = false, providers = [] }: Props) {
    const base = `/${area}/listings/${listing.id}/applications`;
    const open = applications.filter((a) => a.status === 'submitted' || a.status === 'shortlisted');
    const shortlisted = open.filter((a) => a.status === 'shortlisted');
    const compare = (shortlisted.length > 1 ? shortlisted : open).slice(0, 6);

    return (
        <BackOfficeShell area={area} title="Rental applications">
            <PageHeader title="Rental applications" description={listing.address} />
            <FlashStatus />
            {compare.length > 1 && (
                <SectionCard title={shortlisted.length > 1 ? 'Compare your shortlist' : 'Compare applications'} className="mb-5">
                    <Compare rows={compare} />
                </SectionCard>
            )}
            <SectionCard title={`${applications.length} ${applications.length === 1 ? 'application' : 'applications'}`}>
                {applications.length === 0 ? (
                    <p className="text-brand-muted">No applications yet. Renters apply from the listing page.</p>
                ) : (
                    <ul className="space-y-4">
                        {applications.map((a) => {
                            const d = a.details;
                            const people = (d.adults?.length ?? 0) + Number(d.children ?? 0);
                            return (
                                <li key={a.id} className="border-brand-line rounded-2xl border p-4">
                                    <details>
                                        <summary className="cursor-pointer">
                                            <span className="font-semibold">{d.name}</span>{' '}
                                            <span className="bg-brand-cream rounded-full px-2 py-0.5 text-xs font-medium">{a.label}</span>
                                            <span className="text-brand-muted text-sm">
                                                {' '}
                                                · {people} {people === 1 ? 'person' : 'people'}
                                                {d.pets?.length ? ` · ${d.pets.length} ${d.pets.length === 1 ? 'pet' : 'pets'}` : ''}
                                                {a.income_ratio !== null ? ` · income ${a.income_ratio}× rent` : ''} · moving {date(a.move_in_on)}
                                            </span>{' '}
                                            <span className="inline-flex items-center gap-1 text-sm">
                                                {a.id_verified ? (
                                                    <>
                                                        <CheckCircle2 className="text-brand-green size-4" aria-hidden /> ID verified
                                                    </>
                                                ) : (
                                                    <>
                                                        <Circle className="size-4" aria-hidden /> ID not verified
                                                    </>
                                                )}
                                            </span>
                                        </summary>
                                        <dl className="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                                            <div>
                                                <dt className="text-brand-muted">Contact</dt>
                                                <dd>
                                                    {d.email} · {d.mobile}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="text-brand-muted">Lives at</dt>
                                                <dd>{d.current_address || 'Not given'}</dd>
                                            </div>
                                            <div>
                                                <dt className="text-brand-muted">Household</dt>
                                                <dd>
                                                    {(d.adults ?? []).map((p) => p.name).join(', ')}
                                                    {Number(d.children ?? 0) > 0 ? `, and ${d.children} children` : ''}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="text-brand-muted">Pets</dt>
                                                <dd>
                                                    {d.pets?.length
                                                        ? d.pets.map((p) => `${p.type}${p.details ? ` (${p.details})` : ''}`).join(', ')
                                                        : 'None'}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="text-brand-muted">Income</dt>
                                                <dd>
                                                    ${d.income_per_week} a week{d.other_income ? `, plus ${d.other_income}` : ''}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="text-brand-muted">Work</dt>
                                                <dd>
                                                    {d.employment?.length
                                                        ? d.employment
                                                              .map(
                                                                  (j) =>
                                                                      `${j.role ? `${j.role}, ` : ''}${j.employer}${j.since ? ` since ${date(j.since)}` : ''}${j.contact ? ` (${j.contact})` : ''}`,
                                                              )
                                                              .join('; ')
                                                        : 'Not given'}
                                                </dd>
                                            </div>
                                            <div className="sm:col-span-2">
                                                <dt className="text-brand-muted">Rental history</dt>
                                                <dd>
                                                    {d.history?.length
                                                        ? d.history
                                                              .map(
                                                                  (h) =>
                                                                      `${h.address} (${date(h.from) ?? '?'} to ${date(h.to) ?? 'now'})${h.reference_name ? `, reference ${h.reference_name} ${h.reference_contact ?? ''}` : ''}`,
                                                              )
                                                              .join('; ')
                                                        : 'None given'}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="text-brand-muted">Offer</dt>
                                                <dd>
                                                    ${a.rent_per_week} a week for {a.lease_months} months
                                                </dd>
                                            </div>
                                            {(a.message || d.about) && (
                                                <div className="sm:col-span-2">
                                                    <dt className="text-brand-muted">In their words</dt>
                                                    <dd className="whitespace-pre-line">{[a.message, d.about].filter(Boolean).join('\n\n')}</dd>
                                                </div>
                                            )}
                                            {a.documents.length > 0 && (
                                                <div className="sm:col-span-2">
                                                    <dt className="text-brand-muted">Documents</dt>
                                                    <dd>
                                                        <ul>
                                                            {a.documents.map((doc) => (
                                                                <li key={doc.id}>
                                                                    {doc.deleted ? (
                                                                        `${doc.label} (deleted)`
                                                                    ) : (
                                                                        <a
                                                                            className="underline"
                                                                            href={`/${area}/listings/${listing.id}/applications/${a.id}/documents/${doc.id}`}
                                                                        >
                                                                            {doc.label}: {doc.name}
                                                                        </a>
                                                                    )}
                                                                </li>
                                                            ))}
                                                        </ul>
                                                    </dd>
                                                </div>
                                            )}
                                        </dl>
                                    </details>
                                    {(a.status === 'submitted' || a.status === 'shortlisted') && <Decide base={base} row={a} />}
                                    {a.status === 'approved' && agency && <Handoff base={base} row={a} providers={providers} />}
                                    {a.status === 'approved' && !agency && (
                                        <a href={`${base}/${a.id}/tenancy.csv`} className={`${button} mt-3 inline-flex items-center`}>
                                            Download the tenancy summary
                                        </a>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
