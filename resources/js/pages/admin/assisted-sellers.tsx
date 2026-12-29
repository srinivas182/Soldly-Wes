import { Link, router } from '@inertiajs/react';
import { Handshake, Mail, Phone } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { Pager, PrivateSellingTabs, SearchBox, StatusPill, when, type Paged } from '@/components/soldly/hq-private-selling';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatPrice } from '@/lib/money';
import { cn } from '@/lib/utils';

export interface AssistedRequest {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    address: string | null;
    suburb: string;
    type: string | null;
    timing: string | null;
    message: string | null;
    status: string;
    agencies: string[];
    /** What the agency paid HQ for this lead (Sprint 70.1). */
    fee_cents?: number;
    received: string | null;
    closes: string;
}

export interface CreditRequest {
    id: number;
    agency: string;
    agent: string;
    seller: string;
    email: string;
    phone: string | null;
    suburb: string;
    fee_cents: number;
    reason: string;
    accepted: string | null;
    requested: string | null;
}

export interface AssistedSellersProps {
    requests: Paged<AssistedRequest>;
    counts: { nobody: number; waiting: number; connected: number };
    filters: { show: string; q: string };
    /** Agencies asking for a lead fee back (Sprint 70.1). */
    credits?: CreditRequest[];
    canDecide?: boolean;
}

function Credits({ credits, canDecide }: { credits: CreditRequest[]; canDecide: boolean }) {
    const decide = (id: number, credit: boolean, agency: string) => {
        const ask = credit
            ? `Credit ${agency}'s fee? It comes off their next invoice and the seller is offered to other agents.`
            : `Let the fee stand for ${agency}?`;
        if (window.confirm(ask)) router.post(`/admin/private-selling/assisted/credits/${id}`, { credit }, { preserveScroll: true });
    };

    return (
        <section aria-labelledby="credits-title" className="mb-5 rounded-2xl border border-amber-300 bg-amber-50 p-5">
            <h2 id="credits-title" className="text-lg font-bold">
                Agencies asking for a lead fee back ({credits.length})
            </h2>
            <p className="text-sm">Check with the seller first if you can. Crediting the fee offers the seller to other agents.</p>
            <ul className="mt-3 space-y-3">
                {credits.map((c) => (
                    <li key={c.id} className="rounded-xl bg-white p-4">
                        <p className="font-semibold">
                            {c.agency} ({c.agent}) paid {formatPrice(c.fee_cents)} for {c.seller}, {c.suburb}
                        </p>
                        <p className="text-brand-muted text-sm">
                            Accepted {when(c.accepted)}. Asked {when(c.requested)}.
                        </p>
                        <p className="mt-2">&ldquo;{c.reason}&rdquo;</p>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {c.phone && (
                                <a
                                    href={`tel:${c.phone}`}
                                    className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-semibold"
                                >
                                    <Phone className="size-4" aria-hidden="true" />
                                    Call the seller
                                </a>
                            )}
                            <a
                                href={`mailto:${c.email}`}
                                className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-semibold"
                            >
                                <Mail className="size-4" aria-hidden="true" />
                                Email the seller
                            </a>
                            {canDecide ? (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => decide(c.id, true, c.agency)}
                                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-white"
                                    >
                                        Credit the fee
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => decide(c.id, false, c.agency)}
                                        className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold"
                                    >
                                        Let it stand
                                    </button>
                                </>
                            ) : (
                                <span className="text-brand-muted self-center text-sm">A super admin decides.</span>
                            )}
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

/** HQ → Private selling → Assisted sellers (Sprint 69.6): home owners who asked for a local agent. */
export default function AssistedSellers({ requests, counts, filters, credits = [], canDecide = false }: AssistedSellersProps) {
    const views = [
        { key: '', label: 'All' },
        { key: 'nobody', label: `No agency yet (${counts.nobody})` },
        { key: 'waiting', label: `Waiting (${counts.waiting})` },
        { key: 'connected', label: `Connected (${counts.connected})` },
        { key: 'closed', label: 'Closed' },
    ];

    return (
        <BackOfficeShell area="admin" title="Assisted sellers">
            <PageHeader
                title="Assisted sellers"
                description="Home owners who asked for a local agent. Verified agencies near them are offered the lead; the first to accept pays the lead fee and gets the seller. Call the ones no agency has taken."
            />
            <PrivateSellingTabs current="Assisted sellers" />
            <FlashStatus />
            {credits.length > 0 && <Credits credits={credits} canDecide={canDecide} />}

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <nav aria-label="Show" className="no-scrollbar flex gap-2 overflow-x-auto">
                    {views.map((v) => (
                        <Link
                            key={v.key}
                            href="/admin/private-selling/assisted"
                            data={{ ...(v.key ? { show: v.key } : {}), ...(filters.q ? { q: filters.q } : {}) }}
                            preserveState
                            aria-current={filters.show === v.key ? 'page' : undefined}
                            className={cn(
                                'inline-flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm font-semibold whitespace-nowrap',
                                filters.show === v.key ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white',
                            )}
                        >
                            {v.label}
                        </Link>
                    ))}
                </nav>
                <SearchBox
                    url="/admin/private-selling/assisted"
                    value={filters.q}
                    keep={filters.show ? { show: filters.show } : {}}
                    label="Search by name, email or address"
                />
            </div>

            {requests.data.length === 0 ? (
                <div className="border-brand-line rounded-2xl border bg-white">
                    <EmptyState icon={Handshake} title={filters.show || filters.q ? 'Nothing here' : 'No assisted sellers yet'}>
                        {filters.show || filters.q ? 'Try All, or another search.' : 'When a home owner asks for a local agent, they appear here.'}
                    </EmptyState>
                </div>
            ) : (
                <ul className="space-y-3">
                    {requests.data.map((r) => (
                        <li
                            key={r.id}
                            className={cn('rounded-2xl border bg-white p-5', r.status === 'No agency yet' ? 'border-red-300' : 'border-brand-line')}
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 className="text-lg font-bold">{r.name}</h2>
                                    <p className="text-brand-muted text-sm">
                                        {[r.address, r.suburb].filter(Boolean).join(', ')}
                                        {r.type ? `. ${r.type.charAt(0).toUpperCase()}${r.type.slice(1)}` : ''}
                                        {r.timing ? `. ${r.timing}` : ''}.
                                    </p>
                                </div>
                                <StatusPill status={r.status} />
                            </div>
                            {r.message && <p className="mt-3">&ldquo;{r.message}&rdquo;</p>}
                            <p className="mt-3 text-sm">
                                {r.agencies.length > 0 ? (
                                    <>
                                        Connected to <span className="font-semibold">{r.agencies.join(', ')}</span>
                                        {r.fee_cents ? `, lead fee ${formatPrice(r.fee_cents)}` : ''}.
                                    </>
                                ) : (
                                    <>
                                        Asked {when(r.received)}. Offer open until {when(r.closes)}.
                                    </>
                                )}
                            </p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <a
                                    href={`mailto:${r.email}`}
                                    aria-label={`Email ${r.name}`}
                                    className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-semibold"
                                >
                                    <Mail className="size-4" aria-hidden="true" />
                                    Email
                                </a>
                                {r.phone && (
                                    <a
                                        href={`tel:${r.phone}`}
                                        className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-semibold"
                                    >
                                        <Phone className="size-4" aria-hidden="true" />
                                        Call {r.phone}
                                    </a>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Pager page={requests} />
        </BackOfficeShell>
    );
}
