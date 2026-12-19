import { router, useForm } from '@inertiajs/react';
import { Download, Search, ShieldCheck, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface FoundContact {
    id: number;
    name: string | null;
    email: string | null;
    mobile: string | null;
    held_by: string;
    conversations: number;
    created_at: string | null;
}

interface PrivacyProps {
    q: string;
    results: {
        contacts: FoundContact[];
        enquiries: number;
        account?: { name: string; email: string; created_at: string | null; listings: number; saved_searches: number } | null;
        payments?: number;
        website_enquiries?: number;
        blocker?: string | null;
    } | null;
}

const field = 'border-brand-line focus-visible:ring-brand-green rounded-xl border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';

function xsrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/** Privacy requests: find, export or delete what SoldSolo holds about one person. */
export default function PrivacyRequests({ q, results }: PrivacyProps) {
    const [query, setQuery] = useState(q);
    const [exporting, setExporting] = useState(false);
    const erase = useForm({ q, confirm: '' });
    const found =
        results !== null &&
        (results.contacts.length > 0 ||
            results.enquiries > 0 ||
            !!results.account ||
            (results.payments ?? 0) > 0 ||
            (results.website_enquiries ?? 0) > 0);

    const search: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/admin/privacy', { q: query }, { preserveState: false });
    };

    const download = async () => {
        setExporting(true);
        const response = await fetch('/admin/privacy/export', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({ q }),
        });
        setExporting(false);
        if (!response.ok) return;
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = 'soldly-privacy-export.json';
        link.click();
        URL.revokeObjectURL(url);
    };

    return (
        <BackOfficeShell area="admin" title="Privacy requests">
            <PageHeader
                title="Privacy requests"
                description="When someone asks what SoldSolo holds about them, or asks for it to be deleted. Search by the email or mobile they gave."
            />

            <form onSubmit={search} className="mb-5 flex flex-wrap gap-2" role="search">
                <label className="sr-only" htmlFor="privacy-q">
                    Email or mobile
                </label>
                <input
                    id="privacy-q"
                    className={`${field} min-w-64 flex-1`}
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder="name@example.com or 0412 345 678"
                />
                <button
                    type="submit"
                    className="bg-brand-ink inline-flex min-h-10 items-center gap-1 rounded-full px-4 text-sm font-semibold text-white"
                >
                    <Search className="size-4" aria-hidden /> Search
                </button>
            </form>

            {results !== null && (
                <SectionCard title={`Records for ${q}`}>
                    {!found ? (
                        <EmptyState icon={ShieldCheck} title="Nothing found">
                            SoldSolo holds no account, payments, contact records or enquiries for this email or mobile.
                        </EmptyState>
                    ) : (
                        <>
                            {results.account && (
                                <div className="border-brand-line mb-4 rounded-xl border p-3 text-sm">
                                    <p>
                                        <b>SoldSolo account:</b> {results.account.name} · {results.account.email}
                                    </p>
                                    <p className="text-brand-muted">
                                        {results.account.listings} listings as a seller · {results.account.saved_searches} saved searches
                                    </p>
                                </div>
                            )}
                            <ul className="divide-brand-line mb-4 divide-y text-sm">
                                {results.contacts.map((c) => (
                                    <li key={c.id} className="py-2">
                                        <b>{c.name ?? 'No name'}</b> · {[c.email, c.mobile].filter(Boolean).join(' · ')}
                                        <span className="text-brand-muted">
                                            {' '}
                                            · held by {c.held_by} · {c.conversations} conversations
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <p className="text-brand-muted mb-4 text-sm">
                                {[
                                    (results.website_enquiries ?? 0) > 0 && `${results.website_enquiries} website enquiries`,
                                    results.enquiries > 0 && `${results.enquiries} older enquiry records`,
                                    (results.payments ?? 0) > 0 && `${results.payments} payments (kept five years for tax law)`,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            {results.blocker && (
                                <p role="status" className="bg-tone-orange-bg text-tone-orange-fg mb-4 rounded-xl px-3 py-2 text-sm">
                                    Cannot delete yet: {results.blocker}
                                </p>
                            )}
                            <div className="flex flex-wrap items-end gap-3">
                                <button
                                    type="button"
                                    onClick={() => void download()}
                                    disabled={exporting}
                                    className="border-brand-line inline-flex min-h-10 items-center gap-1 rounded-full border px-4 text-sm font-semibold"
                                >
                                    <Download className="size-4" aria-hidden /> {exporting ? 'Preparing…' : 'Download everything (JSON)'}
                                </button>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        erase.delete('/admin/privacy', { preserveScroll: true });
                                    }}
                                    className="flex flex-wrap items-end gap-2"
                                >
                                    <label className="text-xs font-medium">
                                        Type DELETE to delete everything for this person
                                        <input
                                            className={`${field} block`}
                                            value={erase.data.confirm}
                                            onChange={(e) => erase.setData('confirm', e.target.value)}
                                        />
                                    </label>
                                    <button
                                        type="submit"
                                        disabled={erase.processing || erase.data.confirm !== 'DELETE' || !!results.blocker}
                                        className="bg-tone-red-fg inline-flex min-h-10 items-center gap-1 rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60"
                                    >
                                        <Trash2 className="size-4" aria-hidden /> Delete
                                    </button>
                                    {erase.data.confirm !== 'DELETE' && !results.blocker && (
                                        <p className="text-brand-muted w-full text-xs">
                                            The Delete button turns on when you type DELETE in capitals.
                                        </p>
                                    )}
                                    {(erase.errors.confirm || (erase.errors as Record<string, string>).q) && (
                                        <p role="alert" className="text-tone-red-fg w-full text-sm">
                                            {erase.errors.confirm ?? (erase.errors as Record<string, string>).q}
                                        </p>
                                    )}
                                </form>
                            </div>
                            <p className="text-brand-muted mt-3 text-xs">
                                Deleting removes their SoldSolo account (with saved searches and alerts), their contact records, conversations,
                                inspection bookings and check-ins with every agency and private seller, and their website enquiries, and clears older
                                enquiry records. Payments are kept for five years because tax law requires it. It cannot be undone. The audit log
                                keeps only that a deletion was made.
                            </p>
                        </>
                    )}
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
