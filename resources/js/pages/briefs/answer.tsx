import { router, useForm } from '@inertiajs/react';
import { Megaphone } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { EmptyState } from '@/components/soldly/empty-state';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';

interface BriefCard {
    id: number;
    summary: string;
    note: string | null;
    posted: string | null;
    my_reply: { kind: string; status: string } | null;
}

interface AnswerProps {
    area: 'seller' | 'agency';
    briefs: BriefCard[];
    homes: { id: string; address: string; live: boolean }[];
    replies_left: number;
    can_reply: boolean;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2.5 outline-none focus-visible:ring-2';
const replyLabel: Record<string, string> = {
    sent: 'Sent',
    seen: 'Seen by the buyer',
    accepted: 'The buyer shared their details',
    declined: 'Not for them',
};

function Answer({ brief, area, homes }: { brief: BriefCard; area: string; homes: AnswerProps['homes'] }) {
    const live = homes.filter((h) => h.live);
    const notLive = homes.filter((h) => !h.live);
    const form = useForm({
        kind: live.length > 0 ? 'listing' : notLive.length > 0 ? 'preview' : 'offmarket',
        listing: (live[0] ?? notLive[0])?.id ?? '',
        text: '',
    });
    const choices = form.data.kind === 'listing' ? live : form.data.kind === 'preview' ? notLive : [];
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/${area}/briefs/${brief.id}/reply`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="mt-3 grid gap-3" noValidate>
            <fieldset>
                <legend className="text-sm font-medium">Answer with</legend>
                <div className="mt-1 flex flex-wrap gap-2 text-sm">
                    {[
                        { value: 'listing', label: 'A home for sale', show: live.length > 0 },
                        { value: 'preview', label: 'A home not live yet', show: notLive.length > 0 },
                        { value: 'offmarket', label: 'An off-market home', show: true },
                    ]
                        .filter((o) => o.show)
                        .map((o) => (
                            <label key={o.value} className="border-brand-line flex min-h-10 items-center gap-2 rounded-full border px-3">
                                <input
                                    type="radio"
                                    name={`kind-${brief.id}`}
                                    checked={form.data.kind === o.value}
                                    onChange={() => {
                                        form.setData('kind', o.value);
                                        form.setData('listing', (o.value === 'listing' ? live[0] : notLive[0])?.id ?? '');
                                    }}
                                />
                                {o.label}
                            </label>
                        ))}
                </div>
            </fieldset>
            {choices.length > 0 && (
                <label className="text-sm font-medium">
                    Which home
                    <select className={field} value={form.data.listing} onChange={(e) => form.setData('listing', e.target.value)}>
                        {choices.map((h) => (
                            <option key={h.id} value={h.id}>
                                {h.address}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.listing} />
                </label>
            )}
            <label className="text-sm font-medium">
                {form.data.kind === 'offmarket'
                    ? 'Describe the home (no address or contact details)'
                    : 'A short message (optional, no contact details)'}
                <textarea rows={3} maxLength={1000} className={field} value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} />
                <InputError message={form.errors.text ?? (form.errors as Record<string, string | undefined>).brief} />
            </label>
            <button
                type="submit"
                disabled={form.processing}
                className="bg-brand-ink min-h-11 justify-self-start rounded-full px-5 font-semibold text-white disabled:opacity-60"
            >
                Send through SoldSolo
            </button>
        </form>
    );
}

/** Buyers wanting homes in the seller's or agency's area: anonymous briefs, answered through SoldSolo. */
export default function BriefAnswers({ area, briefs, homes, replies_left, can_reply }: AnswerProps) {
    const [open, setOpen] = useState<number | null>(null);

    return (
        <BackOfficeShell area={area} title="Buyers wanting homes">
            <PageHeader
                title="Buyers wanting homes"
                description="Buyers in the suburbs around your homes say what they want. You see no names or contact details; if a buyer is interested in your answer, they share them."
            />
            <FlashStatus />
            {!can_reply && (
                <p className="bg-tone-orange-bg text-tone-orange-fg mb-4 rounded-xl p-3 text-sm">
                    Answering briefs comes with the Pro and Network plans.
                </p>
            )}
            <SectionCard title={`${briefs.length} ${briefs.length === 1 ? 'brief' : 'briefs'} near your homes`}>
                {briefs.length === 0 ? (
                    <EmptyState icon={Megaphone} title="No briefs near your homes yet">
                        When buyers post briefs for suburbs near your homes, they appear here.
                    </EmptyState>
                ) : (
                    <ul className="divide-brand-line divide-y">
                        {briefs.map((b) => (
                            <li key={b.id} className="py-4">
                                <p className="font-medium">{b.summary}</p>
                                {b.note && <p className="text-brand-muted mt-1 text-sm">“{b.note}”</p>}
                                <p className="text-brand-muted mt-1 text-xs">Posted {b.posted}</p>
                                {b.my_reply ? (
                                    <p className="mt-2">
                                        <StatusBadge tone={b.my_reply.status === 'accepted' ? 'green' : 'gray'}>
                                            You answered: {replyLabel[b.my_reply.status] ?? b.my_reply.status}
                                        </StatusBadge>
                                    </p>
                                ) : can_reply && replies_left > 0 ? (
                                    open === b.id ? (
                                        <Answer brief={b} area={area} homes={homes} />
                                    ) : (
                                        <div className="mt-2 flex flex-wrap gap-3 text-sm">
                                            <button
                                                type="button"
                                                onClick={() => setOpen(b.id)}
                                                className="bg-brand-ink min-h-11 rounded-full px-4 font-semibold text-white"
                                            >
                                                Answer with a home
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    const reason = window.prompt('What is wrong with this brief?');
                                                    if (reason) {
                                                        router.post(`/${area}/briefs/${b.id}/report`, { reason }, { preserveScroll: true });
                                                    }
                                                }}
                                                className="text-tone-red-fg min-h-11 px-2 underline"
                                            >
                                                Report
                                            </button>
                                        </div>
                                    )
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
                {can_reply && <p className="text-brand-muted mt-3 text-xs">{replies_left} answers left this week.</p>}
            </SectionCard>
        </BackOfficeShell>
    );
}
