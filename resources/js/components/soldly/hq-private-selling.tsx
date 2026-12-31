import { Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import { LinkTabs } from '@/components/soldly/link-tabs';
import { cn } from '@/lib/utils';

/** The pages of HQ → Private selling, as tabs (Sprint 69.6). */
export function PrivateSellingTabs({ current }: { current: string }) {
    return (
        <LinkTabs
            label="Private selling"
            current={current}
            tabs={[
                { label: 'Desk', href: '/admin/private-selling' },
                { label: 'Sellers', href: '/admin/private-selling/sellers' },
                { label: 'Live listings', href: '/admin/private-selling/live' },
                { label: 'Assisted sellers', href: '/admin/private-selling/assisted' },
                { label: 'Buyer follow-up', href: '/admin/private-selling/follow-up' },
                { label: 'Portal publishing', href: '/admin/private-selling/portals' },
                { label: 'Private numbers', href: '/admin/private-selling/numbers' },
            ]}
        />
    );
}

export interface Paged<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

/** Previous and next, with where you are (Sprint 69.6). */
export function Pager({ page }: { page: Paged<unknown> }) {
    if (page.last_page <= 1) return null;
    const link = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold';

    return (
        <nav aria-label="Pages" className="mt-4 flex items-center justify-between gap-3">
            {page.prev_page_url ? (
                <Link href={page.prev_page_url} preserveScroll className={link}>
                    Previous
                </Link>
            ) : (
                <span />
            )}
            <span className="text-brand-muted text-sm">
                Page {page.current_page} of {page.last_page}
            </span>
            {page.next_page_url ? (
                <Link href={page.next_page_url} preserveScroll className={link}>
                    Next
                </Link>
            ) : (
                <span />
            )}
        </nav>
    );
}

/** A search box that keeps the page's other filters (Sprint 69.6). */
export function SearchBox({ url, value, keep, label }: { url: string; value: string; keep: Record<string, string>; label: string }) {
    const [q, setQ] = useState(value);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get(url, { ...keep, q }, { preserveState: true, replace: true });
    };

    return (
        <form role="search" onSubmit={submit} className="flex min-w-0 flex-1 gap-2">
            <label htmlFor="hq-search" className="sr-only">
                {label}
            </label>
            <input
                id="hq-search"
                type="search"
                value={q}
                onChange={(e) => setQ(e.target.value)}
                placeholder={label}
                className="border-brand-line min-h-11 w-full min-w-0 rounded-full border px-4 text-sm"
            />
            <button
                type="submit"
                className="bg-brand-ink inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-full px-4 text-sm font-semibold text-white"
            >
                <Search className="size-4" aria-hidden="true" />
                Search
            </button>
        </form>
    );
}

const TONE: Record<string, string> = {
    'No agency yet': 'bg-red-50 text-red-800',
    'Waiting for an agency': 'bg-amber-50 text-amber-900',
    'Agency connected': 'bg-brand-mint text-brand-green',
    Closed: 'bg-gray-100 text-gray-700',
};

export function StatusPill({ status }: { status: string }) {
    return (
        <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap', TONE[status] ?? 'bg-gray-100 text-gray-800')}>
            {status}
        </span>
    );
}

export const when = (iso: string | null) =>
    iso ? new Date(iso).toLocaleDateString('en-AU', { day: 'numeric', month: 'short', year: 'numeric' }) : '';
