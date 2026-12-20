import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { SectionCard } from '@/components/soldly/section-card';
import { type SuburbOption, SuburbPicker } from '@/components/soldly/suburb-picker';
import { type SharedData } from '@/types';

export interface AgencyOffice {
    id: number;
    name: string;
    street_address: string | null;
    suburb: SuburbOption | null;
    phone: string | null;
    email: string | null;
    is_head_office: boolean;
    members: number;
    listings: number;
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1.5 block w-full rounded-xl border bg-white px-4 py-2.5 outline-none focus-visible:ring-2';
const primary = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white disabled:opacity-60';
const quiet = 'text-brand-green min-h-11 px-2 text-sm font-semibold underline underline-offset-4';

async function fetchOfficeSuburbs(query: string): Promise<SuburbOption[]> {
    const response = await fetch(`/agency/offices/suburbs?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });

    return response.ok ? ((await response.json()) as { data: SuburbOption[] }).data : [];
}

/**
 * The agency's offices on Set up your agency (Sprint 48.23): add, change, choose the head office,
 * remove. Plans are sold by number of offices, so the limit is shown and checked.
 */
export function AgencyOffices({
    offices,
    limit,
    canEdit,
    fetchSuburbs = fetchOfficeSuburbs,
}: {
    offices: AgencyOffice[];
    limit: number | null;
    canEdit: boolean;
    fetchSuburbs?: (query: string) => Promise<SuburbOption[]>;
}) {
    const [editing, setEditing] = useState<number | 'new' | null>(offices.length === 0 && canEdit ? 'new' : null);
    const status = usePage<SharedData>().props.flash?.status;
    const message = typeof status === 'string' && /office/i.test(status) ? status : null;
    const full = limit !== null && offices.length >= limit;
    const allowance =
        limit === null ? 'Your plan includes as many offices as you need.' : `Your plan includes ${limit} ${limit === 1 ? 'office' : 'offices'}.`;

    return (
        <div id="offices" className="mt-5 scroll-mt-24">
            <SectionCard title="Offices">
                <p className="text-brand-muted text-sm">
                    Add each office you work from. Brand kits and templates can be set per office. {allowance}{' '}
                    {full && canEdit && (
                        <>
                            To add another, move to a bigger plan in{' '}
                            <Link href="/agency/billing" className="text-brand-green font-semibold underline underline-offset-4">
                                Billing
                            </Link>
                            .
                        </>
                    )}
                </p>
                {message && (
                    <p role="status" className="bg-tone-green-bg text-tone-green-fg mt-3 rounded-xl px-4 py-2 text-sm font-medium">
                        {message}
                    </p>
                )}
                {canEdit && editing === null && !full && (
                    <button type="button" className={`${primary} mt-4`} onClick={() => setEditing('new')}>
                        Add an office
                    </button>
                )}
                {offices.length === 0 && editing !== 'new' && <p className="mt-4 font-medium">No offices yet. Add your head office first.</p>}
                <ul className="mt-4 space-y-3">
                    {offices.map((office) =>
                        editing === office.id ? (
                            <li key={office.id}>
                                <OfficeForm office={office} fetchSuburbs={fetchSuburbs} onDone={() => setEditing(null)} />
                            </li>
                        ) : (
                            <li key={office.id} className="border-brand-line rounded-xl border p-4">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">
                                            {office.name}
                                            {office.is_head_office && (
                                                <span className="bg-tone-green-bg text-tone-green-fg ml-2 rounded-full px-2.5 py-0.5 text-xs font-semibold">
                                                    Head office
                                                </span>
                                            )}
                                        </p>
                                        <p className="text-brand-muted text-sm">
                                            {[office.street_address, office.suburb?.label].filter(Boolean).join(', ') || 'No address yet'}
                                        </p>
                                        <p className="text-brand-muted text-sm">
                                            {[office.phone, office.email].filter(Boolean).join(' · ')}
                                            {(office.phone || office.email) && ' · '}
                                            {office.members} team {office.members === 1 ? 'member' : 'members'} · {office.listings}{' '}
                                            {office.listings === 1 ? 'listing' : 'listings'}
                                        </p>
                                    </div>
                                    {canEdit && editing === null && (
                                        <OfficeActions office={office} others={offices.length > 1} onEdit={() => setEditing(office.id)} />
                                    )}
                                </div>
                            </li>
                        ),
                    )}
                    {editing === 'new' && (
                        <li>
                            <OfficeForm office={null} first={offices.length === 0} fetchSuburbs={fetchSuburbs} onDone={() => setEditing(null)} />
                        </li>
                    )}
                </ul>
            </SectionCard>
        </div>
    );
}

function OfficeActions({ office, others, onEdit }: { office: AgencyOffice; others: boolean; onEdit: () => void }) {
    const [confirming, setConfirming] = useState(false);
    const [makingHead, setMakingHead] = useState(false);
    const [error, setError] = useState<string | null>(null);

    // Moving the head office is asked first (QA round 4, J3-08): the address shows on invoices and the storefront.
    if (makingHead) {
        return (
            <div className="max-w-sm text-sm" role="group" aria-label={`Make ${office.name} the head office`}>
                <p>
                    Make {office.name} the head office? Its address is used on your tax invoices, the storefront and portal listings. The current head
                    office stays as a normal office.
                </p>
                <div className="mt-2 flex gap-2">
                    <button
                        type="button"
                        className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-white"
                        onClick={() =>
                            router.post(
                                `/agency/offices/${office.id}/head`,
                                {},
                                {
                                    preserveScroll: true,
                                    onError: (e) => setError(e.office ?? 'Could not change the head office.'),
                                    onFinish: () => setMakingHead(false),
                                },
                            )
                        }
                    >
                        Yes, make it the head office
                    </button>
                    <button type="button" className={quiet} onClick={() => setMakingHead(false)}>
                        Cancel
                    </button>
                </div>
            </div>
        );
    }

    if (confirming) {
        return (
            <div className="max-w-sm text-sm" role="group" aria-label={`Remove ${office.name}`}>
                <p>
                    Remove {office.name}? Team members and listings on it are kept and no longer have an office. Its own brand kit, if it has one, is
                    removed.
                </p>
                <div className="mt-2 flex gap-2">
                    <button
                        type="button"
                        className="bg-tone-red-fg inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-white"
                        onClick={() =>
                            router.delete(`/agency/offices/${office.id}`, {
                                preserveScroll: true,
                                onError: (e) => setError(e.office ?? 'Could not remove the office.'),
                                onFinish: () => setConfirming(false),
                            })
                        }
                    >
                        Yes, remove it
                    </button>
                    <button type="button" className={quiet} onClick={() => setConfirming(false)}>
                        Cancel
                    </button>
                </div>
            </div>
        );
    }

    return (
        <div className="flex flex-wrap items-center gap-1">
            <button type="button" className={quiet} onClick={onEdit} aria-label={`Change ${office.name}`}>
                Change
            </button>
            {!office.is_head_office && (
                <button type="button" className={quiet} onClick={() => setMakingHead(true)} aria-label={`Make ${office.name} the head office`}>
                    Make head office
                </button>
            )}
            {!(office.is_head_office && others) && (
                <button type="button" className={quiet} onClick={() => setConfirming(true)} aria-label={`Remove ${office.name}`}>
                    Remove
                </button>
            )}
            {error && (
                <p role="alert" className="text-tone-red-fg w-full text-sm">
                    {error}
                </p>
            )}
        </div>
    );
}

function OfficeForm({
    office,
    first = false,
    fetchSuburbs,
    onDone,
}: {
    office: AgencyOffice | null;
    first?: boolean;
    fetchSuburbs: (query: string) => Promise<SuburbOption[]>;
    onDone: () => void;
}) {
    const [suburbs, setSuburbs] = useState<SuburbOption[]>(office?.suburb ? [office.suburb] : []);
    const form = useForm({
        name: office?.name ?? (first ? 'Head office' : ''),
        street_address: office?.street_address ?? '',
        suburb_id: office?.suburb?.id ?? (null as number | null),
        phone: office?.phone ?? '',
        email: office?.email ?? '',
    });
    const key = office ? `office-${office.id}` : 'office-new';

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (office) {
            form.put(`/agency/offices/${office.id}`, options);
        } else {
            form.post('/agency/offices', options);
        }
    };

    return (
        <form
            onSubmit={submit}
            className="border-brand-line space-y-4 rounded-xl border p-4"
            noValidate
            aria-label={office ? `Change ${office.name}` : 'New office'}
        >
            <p className="font-semibold">{office ? `Change ${office.name}` : first ? 'Your head office' : 'New office'}</p>
            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <label htmlFor={`${key}-name`} className="font-medium">
                        Office name
                    </label>
                    <input id={`${key}-name`} className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <InputError message={form.errors.name} className="mt-1" />
                </div>
                <div>
                    <label htmlFor={`${key}-street`} className="font-medium">
                        Street address
                    </label>
                    <input
                        id={`${key}-street`}
                        className={field}
                        autoComplete="street-address"
                        value={form.data.street_address}
                        onChange={(e) => form.setData('street_address', e.target.value)}
                    />
                    <InputError message={form.errors.street_address} className="mt-1" />
                </div>
            </div>
            <SuburbPicker
                label="Suburb"
                max={1}
                value={suburbs}
                fetchSuburbs={fetchSuburbs}
                error={form.errors.suburb_id}
                onChange={(value) => {
                    setSuburbs(value);
                    form.setData('suburb_id', value[0]?.id ?? null);
                }}
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <label htmlFor={`${key}-phone`} className="font-medium">
                        Phone <span className="text-brand-muted font-normal">(optional)</span>
                    </label>
                    <input
                        id={`${key}-phone`}
                        type="tel"
                        className={field}
                        value={form.data.phone}
                        onChange={(e) => form.setData('phone', e.target.value)}
                    />
                    <InputError message={form.errors.phone} className="mt-1" />
                </div>
                <div>
                    <label htmlFor={`${key}-email`} className="font-medium">
                        Email <span className="text-brand-muted font-normal">(optional)</span>
                    </label>
                    <input
                        id={`${key}-email`}
                        type="email"
                        className={field}
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                    <InputError message={form.errors.email} className="mt-1" />
                </div>
            </div>
            {first && <p className="text-brand-muted text-sm">Your first office is your head office. You can change this later.</p>}
            <div className="flex flex-wrap items-center gap-2">
                <button type="submit" className={primary} disabled={form.processing}>
                    {form.processing ? 'Saving…' : office ? 'Save office' : 'Add office'}
                </button>
                <button type="button" className={quiet} onClick={onDone}>
                    Cancel
                </button>
            </div>
        </form>
    );
}
