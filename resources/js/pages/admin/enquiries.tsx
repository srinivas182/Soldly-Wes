import { plural } from '@/lib/plural';
import { Link, router } from '@inertiajs/react';
import { Inbox } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

interface Enquiry {
    id: number;
    type: 'partner' | 'general';
    type_label: string;
    status: string;
    name: string;
    email: string;
    phone: string | null;
    agency_name: string | null;
    offices: number | null;
    state: string | null;
    message: string | null;
    created_at: string;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

interface EnquiriesProps {
    enquiries: Paginated<Enquiry>;
    filters: { status: string | null; type: string | null };
    counts: { new: number };
    statuses: { value: string; label: string }[];
}

const filterClass = (on: boolean) =>
    `inline-flex min-h-9 items-center rounded-full border px-4 text-sm font-medium ${on ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white'}`;

/** Super admin inbox: demo and trial requests from agencies, and contact-page questions. */
export default function Enquiries({ enquiries, filters, counts, statuses }: EnquiriesProps) {
    const setStatus = (id: number, status: string) => router.patch(`/admin/enquiries/${id}`, { status }, { preserveScroll: true });

    return (
        <BackOfficeShell area="admin" title="Enquiries">
            <PageHeader title="Enquiries" description={`${counts.new} new · ${enquiries.total} shown`} />
            <nav aria-label="Filter enquiries" className="mb-5 flex flex-wrap gap-2">
                <Link href="/admin/enquiries" className={filterClass(!filters.status && !filters.type)}>
                    All
                </Link>
                <Link href="/admin/enquiries?type=partner" className={filterClass(filters.type === 'partner')}>
                    Agencies
                </Link>
                <Link href="/admin/enquiries?type=feedback" className={filterClass(filters.type === 'feedback')}>
                    Beta feedback
                </Link>
                {statuses.map((s) => (
                    <Link key={s.value} href={`/admin/enquiries?status=${s.value}`} className={filterClass(filters.status === s.value)}>
                        {s.label}
                    </Link>
                ))}
            </nav>
            {enquiries.data.length === 0 ? (
                <EmptyState icon={Inbox} title="No enquiries yet">
                    Demo requests and contact-page questions will appear here.
                </EmptyState>
            ) : (
                <ul className="space-y-3">
                    {enquiries.data.map((e) => (
                        <li key={e.id} className="border-brand-line rounded-2xl border bg-white p-5">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p className="font-semibold">
                                        {e.agency_name ?? e.name}
                                        <span className="bg-tone-gray-bg text-tone-gray-fg ml-2 rounded-full px-2.5 py-0.5 text-xs font-medium">
                                            {e.type_label}
                                        </span>
                                    </p>
                                    <p className="text-brand-muted text-sm">
                                        {e.name} ·{' '}
                                        <a href={`mailto:${e.email}`} className="underline">
                                            {e.email}
                                        </a>
                                        {e.phone && (
                                            <>
                                                {' '}
                                                ·{' '}
                                                <a href={`tel:${e.phone}`} className="underline">
                                                    {e.phone}
                                                </a>
                                            </>
                                        )}
                                        {e.offices && <> · {plural(e.offices, 'office')}</>}
                                        {e.state && <> · {e.state}</>}
                                    </p>
                                    <p className="text-brand-muted text-xs">
                                        {new Date(e.created_at).toLocaleString('en-AU', { dateStyle: 'medium', timeStyle: 'short' })}
                                    </p>
                                </div>
                                <label className="text-sm">
                                    <span className="sr-only">Status for {e.name}</span>
                                    <select
                                        className="border-brand-line rounded-lg border bg-white px-3 py-2"
                                        value={e.status}
                                        onChange={(ev) => setStatus(e.id, ev.target.value)}
                                    >
                                        {statuses.map((s) => (
                                            <option key={s.value} value={s.value}>
                                                {s.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </div>
                            {e.message && <p className="mt-3 whitespace-pre-line">{e.message}</p>}
                        </li>
                    ))}
                </ul>
            )}
            {enquiries.links.length > 3 && (
                <nav aria-label="Pages" className="mt-5 flex flex-wrap gap-2">
                    {enquiries.links.map((l, i) =>
                        l.url ? <Link key={i} href={l.url} className={filterClass(l.active)} dangerouslySetInnerHTML={{ __html: l.label }} /> : null,
                    )}
                </nav>
            )}
        </BackOfficeShell>
    );
}
