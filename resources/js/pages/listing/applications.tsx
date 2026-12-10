import { CheckCircle2, Circle } from 'lucide-react';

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
    status: string;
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
}

const date = (iso: string | null | undefined) =>
    iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' }) : null;

/** Applications for a rental home (Sprint 17.3). */
export default function Applications({ area, listing, applications }: Props) {
    return (
        <BackOfficeShell area={area} title="Rental applications">
            <PageHeader title="Rental applications" description={listing.address} />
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
                                            <span className="font-semibold">{d.name}</span>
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
                                </li>
                            );
                        })}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
