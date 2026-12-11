import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { AgencyCard, type AgencyCardData } from '@/components/soldly/agency-card';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Option = AgencyCardData & { full_service: string | null };

interface FullServiceProps {
    listings: { id: string; address: string; options: Option[]; refund: { amount: string; until: string | null } | null }[];
    moves: {
        id: number;
        address: string;
        agency: string;
        status: string;
        commission: string | null;
        marketing: string | null;
        agency_note: string | null;
        referral: number;
        decline_reason: string | null;
        refund: string | null;
        sign_url: string | null;
    }[];
    referral_percent: number;
}

const statusText: Record<string, string> = {
    requested: 'Waiting for the agency to reply',
    agreement_sent: 'Waiting for you to sign',
    moved: 'Moved',
    declined: 'The agency said no',
    cancelled: 'Cancelled',
};

function Ask({ listing, option, referral }: { listing: string; option: Option; referral: number }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ listing, agency_id: option.id, note: '', agree: false as boolean });

    return (
        <AgencyCard agency={option}>
            {option.full_service && <p className="text-sm">{option.full_service}</p>}
            {open ? (
                <form
                    className="grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/get-help/full-service', { preserveScroll: true });
                    }}
                >
                    <label className="text-sm font-medium">
                        Anything they should know? (optional)
                        <textarea
                            className="border-brand-line mt-1 block w-full rounded-xl border px-3 py-2"
                            rows={3}
                            maxLength={1000}
                            value={form.data.note}
                            onChange={(e) => form.setData('note', e.target.value)}
                        />
                    </label>
                    <label className="flex items-start gap-2 text-sm">
                        <input type="checkbox" className="mt-1" checked={form.data.agree} onChange={(e) => form.setData('agree', e.target.checked)} />
                        <span>
                            I understand the agency replies with its commission and costs, I sign before anything moves, and the agency pays SoldSolo{' '}
                            {referral}% of its commission as a referral fee (it doesn't change what I pay).
                        </span>
                    </label>
                    <InputError message={form.errors.agree} />
                    <InputError message={form.errors.agency_id} />
                    <div>
                        <button type="submit" disabled={form.processing} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                            Ask {option.name}
                        </button>
                    </div>
                </form>
            ) : (
                <button type="button" className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white" onClick={() => setOpen(true)}>
                    Ask about full service
                </button>
            )}
        </AgencyCard>
    );
}

/** Change to full service: ask a local agency to take over the sale. */
export default function FullService({ listings, moves, referral_percent }: FullServiceProps) {
    return (
        <BackOfficeShell area="seller" title="Change to full service">
            <PageHeader
                title="Change to full service"
                description="Want an agency to take over? Ask one of these. Your listing, documents, inspections, offers and buyers move with you once you sign."
            />
            <FlashStatus />
            <p>
                <Link href="/get-help" className="underline">
                    Back to Get Help
                </Link>
            </p>
            {moves.length > 0 && (
                <SectionCard title="Your requests">
                    <ul className="divide-brand-line divide-y text-sm">
                        {moves.map((m) => (
                            <li key={m.id} className="grid gap-1 py-3">
                                <p className="font-medium">
                                    {m.agency} · {m.address} · {statusText[m.status] ?? m.status}
                                </p>
                                {m.commission && (
                                    <p>
                                        Commission {m.commission}% of the sale price · marketing {m.marketing}. {m.agency} pays SoldSolo {m.referral}%
                                        of its commission; it doesn't change what you pay.
                                    </p>
                                )}
                                {m.agency_note && <p>Their note: {m.agency_note}</p>}
                                {m.decline_reason && m.status === 'declined' && <p>They said: {m.decline_reason}</p>}
                                {m.refund && <p>Refunded for the unused part of your package: {m.refund}</p>}
                                <div className="flex gap-2">
                                    {m.sign_url && (
                                        <a href={m.sign_url} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                                            Read and sign
                                        </a>
                                    )}
                                    {['requested', 'agreement_sent'].includes(m.status) && (
                                        <button
                                            type="button"
                                            className="border-brand-line rounded-xl border px-4 py-2"
                                            onClick={() => router.post(`/get-help/full-service/${m.id}/cancel`, {}, { preserveScroll: true })}
                                        >
                                            Cancel the request
                                        </button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            {listings.length === 0 ? (
                <SectionCard title="Nothing to move">
                    <p className="text-sm">You don't have a private listing that can move to an agency.</p>
                </SectionCard>
            ) : (
                listings.map((l) => (
                    <SectionCard key={l.id} title={l.address}>
                        {l.refund && (
                            <p className="bg-brand-mint mb-3 rounded-xl p-3 text-sm">
                                If you move before {l.refund.until}, we refund the unused part of your package: about {l.refund.amount} today.
                            </p>
                        )}
                        {l.options.length === 0 ? (
                            <p className="text-sm">No local agencies offer full service here yet.</p>
                        ) : (
                            <div className="grid gap-4 md:grid-cols-3">
                                {l.options.map((o) => (
                                    <Ask key={o.id} listing={l.id} option={o} referral={referral_percent} />
                                ))}
                            </div>
                        )}
                    </SectionCard>
                ))
            )}
        </BackOfficeShell>
    );
}
