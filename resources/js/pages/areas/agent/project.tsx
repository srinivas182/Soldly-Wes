import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { LotTable, ReservationList, type LotRow, type ReservationRow } from '@/components/soldly/project-stock';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';

type Project = {
    id: number;
    name: string;
    developer_name: string | null;
    suburb_name: string;
    state: string;
    description: string | null;
    hold_hours: number;
    max_holds_per_agent: number;
    paid_on_exchange_percent: number;
    commission_type: string;
    commission_value: number;
    kind: string;
    completion_date: string | null;
};

type ReserveForm = { buyer_name: string; buyer_email: string; buyer_phone: string; buyer_solicitor: string; foreign_buyer: boolean; notes: string };

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 font-normal';

/** Live availability, holds and reservations for one project (Sprint 18.4). */
export default function AgentProject({
    project,
    lots,
    reservations,
    documents,
}: {
    project: Project;
    lots: LotRow[];
    reservations: ReservationRow[];
    documents: { id: number; title: string; url: string }[];
}) {
    const [reserving, setReserving] = useState<LotRow | null>(null);
    const form = useForm<ReserveForm>({ buyer_name: '', buyer_email: '', buyer_phone: '', buyer_solicitor: '', foreign_buyer: false, notes: '' });
    const base = `/agent/projects/${project.id}/lots`;
    const commission = (price: number) =>
        project.commission_type === 'flat' ? project.commission_value * 100 : Math.round((price * project.commission_value) / 100);

    return (
        <BackOfficeShell area="agent" title={project.name}>
            <PageHeader
                title={project.name}
                description={`${project.kind} · ${project.suburb_name} ${project.state}${project.developer_name ? ` · by ${project.developer_name}` : ''}${project.completion_date ? ` · completion ${project.completion_date}` : ''}`}
            />
            <FlashStatus />
            <div className="grid gap-5">
                <p className="text-sm">
                    Hold up to {project.max_holds_per_agent} lots for {project.hold_hours} hours while your buyer decides. Commission:{' '}
                    {project.commission_type === 'flat'
                        ? `${formatCentsExact(project.commission_value * 100)} a lot`
                        : `${project.commission_value}% of the price`}
                    , {project.paid_on_exchange_percent}% at exchange and the rest at settlement.
                </p>
                {reserving && (
                    <SectionCard
                        title={`Reserve lot ${reserving.lot_number} (${formatCentsExact(reserving.price_cents)}, your commission ${formatCentsExact(commission(reserving.price_cents))})`}
                    >
                        <form
                            className="grid gap-3 text-sm sm:grid-cols-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(`${base}/${reserving.id}/reserve`, {
                                    preserveScroll: true,
                                    onSuccess: () => (form.reset(), setReserving(null)),
                                });
                            }}
                        >
                            <label className="font-medium">
                                Buyer’s name
                                <input className={field} value={form.data.buyer_name} onChange={(e) => form.setData('buyer_name', e.target.value)} />
                                <InputError message={form.errors.buyer_name} />
                            </label>
                            <label className="font-medium">
                                Buyer’s email
                                <input
                                    type="email"
                                    className={field}
                                    value={form.data.buyer_email}
                                    onChange={(e) => form.setData('buyer_email', e.target.value)}
                                />
                                <InputError message={form.errors.buyer_email} />
                            </label>
                            <label className="font-medium">
                                Buyer’s phone
                                <input
                                    type="tel"
                                    className={field}
                                    value={form.data.buyer_phone}
                                    onChange={(e) => form.setData('buyer_phone', e.target.value)}
                                />
                            </label>
                            <label className="font-medium">
                                Their solicitor or conveyancer
                                <input
                                    className={field}
                                    value={form.data.buyer_solicitor}
                                    onChange={(e) => form.setData('buyer_solicitor', e.target.value)}
                                />
                            </label>
                            <label className="flex items-start gap-2 sm:col-span-2">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={form.data.foreign_buyer}
                                    onChange={(e) => form.setData('foreign_buyer', e.target.checked)}
                                />
                                <span>
                                    The buyer is a foreign person (they need foreign investment approval, or the developer’s exemption certificate).
                                </span>
                            </label>
                            <label className="font-medium sm:col-span-2">
                                Notes for the developer
                                <textarea
                                    rows={2}
                                    className={field}
                                    value={form.data.notes}
                                    onChange={(e) => form.setData('notes', e.target.value)}
                                />
                            </label>
                            <InputError message={(form.errors as Record<string, string>).lot} />
                            <p className="sm:col-span-2">
                                The deposit is paid to the trust account or the developer’s solicitor, never through SoldSolo.
                            </p>
                            <span className="flex gap-2">
                                <button
                                    type="submit"
                                    className="bg-brand-ink min-h-11 rounded-full px-5 font-semibold text-white"
                                    disabled={form.processing}
                                >
                                    Send reservation
                                </button>
                                <button
                                    type="button"
                                    className="border-brand-ink min-h-11 rounded-full border px-4 font-semibold"
                                    onClick={() => setReserving(null)}
                                >
                                    Cancel
                                </button>
                            </span>
                        </form>
                    </SectionCard>
                )}
                <SectionCard title="Lots">
                    <LotTable
                        lots={lots}
                        actions={(l) =>
                            l.status === 'available' ? (
                                <>
                                    <button
                                        type="button"
                                        className="underline"
                                        onClick={() => router.post(`${base}/${l.id}/hold`, {}, { preserveScroll: true })}
                                    >
                                        Hold
                                    </button>
                                    <button type="button" className="underline" onClick={() => setReserving(l)}>
                                        Reserve
                                    </button>
                                </>
                            ) : l.status === 'held' && l.mine ? (
                                <>
                                    <button type="button" className="underline" onClick={() => setReserving(l)}>
                                        Reserve
                                    </button>
                                    <button
                                        type="button"
                                        className="underline"
                                        onClick={() => router.post(`${base}/${l.id}/release`, {}, { preserveScroll: true })}
                                    >
                                        Release
                                    </button>
                                </>
                            ) : null
                        }
                    />
                </SectionCard>
                <SectionCard title="Your reservations">
                    <ReservationList reservations={reservations} />
                </SectionCard>
                {(documents.length > 0 || project.description) && (
                    <SectionCard title="About the project">
                        {project.description && <p className="text-sm whitespace-pre-line">{project.description}</p>}
                        <ul className="mt-2 text-sm">
                            {documents.map((d) => (
                                <li key={d.id}>
                                    <a href={d.url} className="underline">
                                        {d.title}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
        </BackOfficeShell>
    );
}
