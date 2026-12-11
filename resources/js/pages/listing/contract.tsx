import { Link, useForm } from '@inertiajs/react';
import { Check, Circle } from 'lucide-react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { formatCentsExact } from '@/lib/money';

interface Contract {
    status: 'needs_details' | 'ordered' | 'in_progress' | 'ready' | 'cancelled';
    label: string;
    owners: string[];
    title_reference: string | null;
    notes: string | null;
    ordered_at: string | null;
    started_at: string | null;
    due_at: string | null;
    ready_at: string | null;
    items: { label: string; done: boolean }[];
}

interface Props {
    listing: { id: string; address: string; state: string };
    bundle: { label: string; price_cents: number } | null;
    available: boolean;
    partner: string;
    contract: Contract | null;
}

const day = (iso: string | null) =>
    iso ? new Date(iso).toLocaleDateString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'Australia/Sydney' }) : null;

/** The seller's contract of sale bundle (Sprint 17.1): order it, confirm the owners, follow its progress. */
export default function ContractPage({ listing, bundle, available, partner, contract }: Props) {
    const form = useForm({
        owners: contract?.owners.length ? [...contract.owners, ''] : ['', ''],
        title_reference: contract?.title_reference ?? '',
        notes: contract?.notes ?? '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(`/seller/listings/${listing.id}/contract`, { preserveScroll: true });
    };
    const steps = contract
        ? [
              { label: 'Ordered', done: contract.status !== 'needs_details', when: day(contract.ordered_at) },
              { label: 'In progress', done: ['in_progress', 'ready'].includes(contract.status), when: day(contract.started_at) },
              { label: 'Ready', done: contract.status === 'ready', when: day(contract.ready_at) },
          ]
        : [];
    const editable = contract && ['needs_details', 'ordered'].includes(contract.status);

    return (
        <BackOfficeShell area="seller" title="Contract of sale">
            <PageHeader title="Contract of sale" description={listing.address} />
            <FlashStatus />
            <div className="space-y-5">
                {!contract && (
                    <SectionCard title="Have your contract prepared">
                        {bundle === null ? (
                            <p>We don’t offer a contract bundle in {listing.state} yet. Your own conveyancer or solicitor can prepare it.</p>
                        ) : (
                            <>
                                <p>
                                    {bundle.label}, prepared by {partner}, a licensed conveyancer, for a fixed {formatCentsExact(bundle.price_cents)}{' '}
                                    including GST. They put the documents in your SoldSolo vault, usually within 5 business days.
                                </p>
                                {['NSW', 'ACT'].includes(listing.state) && (
                                    <p className="mt-2">
                                        In {listing.state} the contract must be ready before a home is advertised. Your listing goes live the moment
                                        it’s in.
                                    </p>
                                )}
                                {available ? (
                                    <Link
                                        href={`/seller/listings/${listing.id}/package`}
                                        className="bg-brand-ink mt-4 inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white"
                                    >
                                        Add it at checkout
                                    </Link>
                                ) : (
                                    <p className="text-brand-muted mt-3">Available soon.</p>
                                )}
                            </>
                        )}
                    </SectionCard>
                )}

                {contract && (
                    <SectionCard title={`Progress: ${contract.label}`}>
                        <ol className="grid gap-3 sm:grid-cols-3">
                            {steps.map((s) => (
                                <li key={s.label} className="flex items-center gap-2">
                                    {s.done ? (
                                        <Check className="text-brand-green size-5" aria-hidden="true" />
                                    ) : (
                                        <Circle className="text-brand-muted size-5" aria-hidden="true" />
                                    )}
                                    <span className={s.done ? 'font-semibold' : ''}>{s.label}</span>
                                    {s.when && <span className="text-brand-muted text-sm">{s.when}</span>}
                                    <span className="sr-only">{s.done ? '(done)' : '(not yet)'}</span>
                                </li>
                            ))}
                        </ol>
                        {contract.due_at && contract.status !== 'ready' && (
                            <p className="text-brand-muted mt-3 text-sm">
                                {partner} aims to have it ready by {day(contract.due_at)}.
                            </p>
                        )}
                        {contract.items.length > 0 && (
                            <ul className="mt-4 space-y-1">
                                {contract.items.map((i) => (
                                    <li key={i.label} className="flex items-center gap-2 text-sm">
                                        {i.done ? (
                                            <Check className="text-brand-green size-4" aria-hidden="true" />
                                        ) : (
                                            <Circle className="size-4" aria-hidden="true" />
                                        )}
                                        {i.label}
                                        {i.done && <span className="sr-only">(in your vault)</span>}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {contract.status === 'ready' && (
                            <Link href={`/seller/listings/${listing.id}/legal`} className="text-brand-green mt-4 inline-block font-medium underline">
                                See the documents in your vault
                            </Link>
                        )}
                    </SectionCard>
                )}

                {contract && editable && (
                    <SectionCard title={contract.status === 'needs_details' ? 'One more step: who owns the home?' : 'Owners and title'}>
                        <form onSubmit={submit} className="space-y-4">
                            <fieldset>
                                <legend className="font-medium">Owners, exactly as named on the title</legend>
                                {form.data.owners.map((owner, i) => (
                                    <div key={i} className="mt-2">
                                        <label htmlFor={`owner-${i}`} className="sr-only">
                                            Owner {i + 1}
                                        </label>
                                        <input
                                            id={`owner-${i}`}
                                            className="border-brand-line block w-full rounded-xl border px-4 py-2.5"
                                            value={owner}
                                            placeholder={i === 0 ? 'Full name' : 'Another owner (optional)'}
                                            onChange={(e) => {
                                                const owners = [...form.data.owners];
                                                owners[i] = e.target.value;
                                                if (i === owners.length - 1 && e.target.value !== '' && owners.length < 6) {
                                                    owners.push('');
                                                }
                                                form.setData('owners', owners);
                                            }}
                                        />
                                    </div>
                                ))}
                                <InputError message={form.errors.owners} className="mt-2" />
                            </fieldset>
                            <div>
                                <label htmlFor="title_reference" className="font-medium">
                                    Title reference <span className="text-brand-muted font-normal">(optional, for example Lot 12 DP 34567)</span>
                                </label>
                                <input
                                    id="title_reference"
                                    className="border-brand-line mt-1.5 block w-full rounded-xl border px-4 py-2.5"
                                    value={form.data.title_reference}
                                    onChange={(e) => form.setData('title_reference', e.target.value)}
                                />
                            </div>
                            <div>
                                <label htmlFor="notes" className="font-medium">
                                    Anything the conveyancer should know <span className="text-brand-muted font-normal">(optional)</span>
                                </label>
                                <textarea
                                    id="notes"
                                    rows={3}
                                    className="border-brand-line mt-1.5 block w-full rounded-xl border px-4 py-2.5"
                                    placeholder="For example: the dishwasher stays, the shed is excluded, there's a shared driveway."
                                    value={form.data.notes}
                                    onChange={(e) => form.setData('notes', e.target.value)}
                                />
                            </div>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white disabled:opacity-50"
                            >
                                {contract.status === 'needs_details' ? 'Send to the conveyancer' : 'Update the details'}
                            </button>
                        </form>
                    </SectionCard>
                )}
            </div>
        </BackOfficeShell>
    );
}
