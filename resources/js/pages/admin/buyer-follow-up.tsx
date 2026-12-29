import { Link, router } from '@inertiajs/react';
import { BellRing, CheckCircle2, Mail, Phone } from 'lucide-react';

import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { Pager, PrivateSellingTabs, when, type Paged } from '@/components/soldly/hq-private-selling';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';
import { cn } from '@/lib/utils';

export interface WaitingEnquiry {
    id: number;
    buyer: string;
    message: string | null;
    received: string;
    hours: number;
    call: boolean;
    reminded: string | null;
    listing: { public_id: string; address: string } | null;
    seller: { id: number; name: string; email: string; phone: string | null } | null;
}

export interface BuyerFollowUpProps {
    enquiries: Paged<WaitingEnquiry>;
    counts: { waiting: number; call: number };
    show: string;
    remindAfter: number;
    callAfter: number;
}

const waited = (hours: number) => (hours < 48 ? `${hours} hours` : `${Math.floor(hours / 24)} days`);

/** HQ → Private selling → Buyer follow-up (Sprint 69.7): buyers waiting on private sellers. */
export default function BuyerFollowUp({ enquiries, counts, show, remindAfter, callAfter }: BuyerFollowUpProps) {
    const remind = (id: number) => router.post(`/admin/private-selling/follow-up/${id}/remind`, {}, { preserveScroll: true });
    const pill = (on: boolean) =>
        cn(
            'inline-flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm font-semibold',
            on ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white',
        );

    return (
        <BackOfficeShell area="admin" title="Buyer follow-up">
            <PageHeader
                title="Buyer follow-up"
                description={`Buyers who asked about a private listing and haven't heard back. We email the seller automatically after ${remindAfter} hours. After ${callAfter} hours, give the seller a call.`}
            />
            <PrivateSellingTabs current="Buyer follow-up" />
            <FlashStatus />

            <nav aria-label="Show" className="mb-4 flex gap-2">
                <Link href="/admin/private-selling/follow-up" aria-current={show === '' ? 'page' : undefined} className={pill(show === '')}>
                    All waiting ({counts.waiting})
                </Link>
                <Link
                    href="/admin/private-selling/follow-up?show=call"
                    aria-current={show === 'call' ? 'page' : undefined}
                    className={pill(show === 'call')}
                >
                    Call the seller ({counts.call})
                </Link>
            </nav>

            {enquiries.data.length === 0 ? (
                <div className="border-brand-line rounded-2xl border bg-white">
                    <EmptyState icon={CheckCircle2} title="No buyers waiting">
                        Every buyer who asked about a private listing has had a reply.
                    </EmptyState>
                </div>
            ) : (
                <ul className="space-y-3">
                    {enquiries.data.map((e) => (
                        <li key={e.id} className={cn('rounded-2xl border bg-white p-5', e.call ? 'border-red-300' : 'border-brand-line')}>
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 className="text-lg font-bold">
                                        {e.buyer} has waited {waited(e.hours)}
                                    </h2>
                                    {e.listing && (
                                        <p className="text-brand-muted text-sm">
                                            About{' '}
                                            <Link href={`/admin/listings?q=${e.listing.public_id}`} className="underline">
                                                {e.listing.address}
                                            </Link>
                                            . Asked {when(e.received)}.
                                        </p>
                                    )}
                                </div>
                                <span
                                    className={cn(
                                        'rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap',
                                        e.call ? 'bg-red-50 text-red-800' : 'bg-amber-50 text-amber-900',
                                    )}
                                >
                                    {e.call ? 'Call the seller' : e.reminded ? 'Seller reminded' : 'Reminder on its way'}
                                </span>
                            </div>
                            {e.message && <p className="mt-3">&ldquo;{e.message}&rdquo;</p>}
                            {e.seller ? (
                                <div className="mt-4 flex flex-wrap items-center gap-2">
                                    <span className="mr-1 text-sm">
                                        Seller:{' '}
                                        <Link href={`/admin/private-selling/sellers/${e.seller.id}`} className="font-semibold underline">
                                            {e.seller.name}
                                        </Link>
                                        {e.reminded ? `, emailed ${when(e.reminded)}` : ''}
                                    </span>
                                    {e.seller.phone && (
                                        <a
                                            href={`tel:${e.seller.phone}`}
                                            className="bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-4 text-sm font-semibold text-white"
                                        >
                                            <Phone className="size-4" aria-hidden="true" />
                                            Call {e.seller.phone}
                                        </a>
                                    )}
                                    <a
                                        href={`mailto:${e.seller.email}`}
                                        aria-label={`Email ${e.seller.name}`}
                                        className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-semibold"
                                    >
                                        <Mail className="size-4" aria-hidden="true" />
                                        Email
                                    </a>
                                    <button
                                        type="button"
                                        onClick={() => remind(e.id)}
                                        aria-label={`Remind ${e.seller.name} now`}
                                        className="border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-semibold"
                                    >
                                        <BellRing className="size-4" aria-hidden="true" />
                                        {e.reminded ? 'Remind again' : 'Remind now'}
                                    </button>
                                </div>
                            ) : (
                                <p className="text-brand-muted mt-3 text-sm">No seller on this listing yet.</p>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <Pager page={enquiries} />
        </BackOfficeShell>
    );
}
