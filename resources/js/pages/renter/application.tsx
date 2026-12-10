import { router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, ShieldCheck, Trash2 } from 'lucide-react';
import { type FormEventHandler, type ReactNode, useState } from 'react';

import InputError from '@/components/input-error';
import StorefrontLayout from '@/layouts/storefront-layout';
import { type SharedData } from '@/types';

type Adult = {
    name: string;
    email?: string;
};
type Pet = {
    type: string;
    details?: string;
};
type Job = {
    employer: string;
    role?: string;
    since?: string;
    contact?: string;
};
type Home = {
    address: string;
    from?: string;
    to?: string;
    rent_per_week?: number | string;
    reference_name?: string;
    reference_contact?: string;
};
interface Profile {
    current_address?: string;
    adults?: Adult[];
    children?: number | string;
    pets?: Pet[];
    employment?: Job[];
    income_per_week?: number | string;
    other_income?: string;
    history?: Home[];
    about?: string;
}

export interface RenterProps {
    listing: {
        url: string;
        address: string;
        price: string;
        beds: number | null;
        baths: number | null;
        photo: string | null;
        slug: string;
        rent_per_week: number | null;
        available_from: string | null;
        applied: boolean;
    } | null;
    signed_in: boolean;
    pending_email: string | null;
    applicant: {
        email: string;
        name: string | null;
        mobile: string | null;
        profile: Profile;
        id_verified: boolean;
        id_check_available: boolean;
        missing: string[];
        documents: { id: number; kind: string; label: string; name: string }[];
        applications: { id: number; address: string | null; status: string; label: string; submitted_at: string | null; can_withdraw: boolean }[];
    } | null;
    kinds: Record<string, string>;
}

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';
const card = 'border-brand-line rounded-2xl border bg-white p-5';
const small = 'border-brand-line min-h-10 rounded-full border bg-white px-4 text-sm font-semibold';

function SignIn({ pendingEmail }: { pendingEmail: string | null }) {
    const email = useForm({ email: pendingEmail ?? '' });
    const code = useForm({ code: '' });

    return (
        <section className={card} aria-labelledby="sign-in-title">
            <h2 id="sign-in-title" className="flex items-center gap-2 text-lg font-semibold">
                <ShieldCheck className="size-5" aria-hidden /> Start with your email
            </h2>
            <p className="text-brand-muted mt-1 text-sm">We'll email you a code. Your application is saved, so you can use it for other homes too.</p>
            <form
                className="mt-3 flex flex-wrap items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    email.post('/renter/code', { preserveScroll: true });
                }}
            >
                <label className="min-w-60 flex-1 text-sm font-medium">
                    Email
                    <input
                        type="email"
                        autoComplete="email"
                        className={field}
                        value={email.data.email}
                        onChange={(e) => email.setData('email', e.target.value)}
                    />
                </label>
                <button type="submit" disabled={email.processing} className={small}>
                    Email me a code
                </button>
            </form>
            <InputError message={email.errors.email} className="mt-1" />
            {pendingEmail && (
                <form
                    className="mt-3 flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        code.post('/renter/verify', { preserveScroll: true });
                    }}
                >
                    <label className="text-sm font-medium">
                        Code sent to {pendingEmail}
                        <input
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            className={field}
                            value={code.data.code}
                            onChange={(e) => code.setData('code', e.target.value)}
                        />
                    </label>
                    <button
                        type="submit"
                        disabled={code.processing}
                        className="bg-brand-ink min-h-10 rounded-full px-4 text-sm font-semibold text-white"
                    >
                        Continue
                    </button>
                    <InputError message={code.errors.code} className="w-full" />
                </form>
            )}
        </section>
    );
}

/** A list of small records (people, pets, jobs, past homes) with add and remove. */
function Rows<T extends object>({
    legend,
    rows,
    blank,
    onChange,
    render,
    max,
    addLabel,
}: {
    legend: string;
    rows: T[];
    blank: T;
    onChange: (rows: T[]) => void;
    render: (row: T, set: (row: T) => void, i: number) => ReactNode;
    max: number;
    addLabel: string;
}) {
    return (
        <fieldset className="grid gap-2">
            <legend className="font-medium">{legend}</legend>
            {rows.map((row, i) => (
                <div key={i} className="border-brand-line grid gap-2 rounded-xl border p-3 sm:grid-cols-2">
                    {render(row, (next) => onChange(rows.map((r, j) => (j === i ? next : r))), i)}
                    <button
                        type="button"
                        className="text-left text-sm underline sm:col-span-2"
                        onClick={() => onChange(rows.filter((_, j) => j !== i))}
                    >
                        Remove
                    </button>
                </div>
            ))}
            {rows.length < max && (
                <button type="button" className={`${small} w-fit`} onClick={() => onChange([...rows, { ...blank }])}>
                    {addLabel}
                </button>
            )}
        </fieldset>
    );
}

function ProfileForm({ applicant }: { applicant: NonNullable<RenterProps['applicant']> }) {
    const p = applicant.profile;
    const form = useForm({
        name: applicant.name ?? '',
        mobile: applicant.mobile ?? '',
        current_address: p.current_address ?? '',
        adults: p.adults?.length ? p.adults : [{ name: applicant.name ?? '', email: applicant.email }],
        children: String(p.children ?? '0'),
        pets: p.pets ?? [],
        employment: p.employment ?? [],
        income_per_week: String(p.income_per_week ?? ''),
        other_income: p.other_income ?? '',
        history: p.history ?? [],
        about: p.about ?? '',
    });
    const err = form.errors as Record<string, string | undefined>;
    const firstError = Object.entries(err).find(([k]) => k.includes('.'))?.[1];

    return (
        <form
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.put('/renter/profile', { preserveScroll: true });
            }}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="text-sm font-medium">
                    Your full name
                    <input autoComplete="name" className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <InputError message={err.name} />
                </label>
                <label className="text-sm font-medium">
                    Mobile
                    <input
                        type="tel"
                        autoComplete="tel"
                        className={field}
                        value={form.data.mobile}
                        onChange={(e) => form.setData('mobile', e.target.value)}
                    />
                    <InputError message={err.mobile} />
                </label>
                <label className="text-sm font-medium sm:col-span-2">
                    Where you live now
                    <input
                        autoComplete="street-address"
                        className={field}
                        value={form.data.current_address}
                        onChange={(e) => form.setData('current_address', e.target.value)}
                    />
                </label>
            </div>
            <Rows<Adult>
                legend="Adults who will live there"
                rows={form.data.adults}
                blank={{ name: '', email: '' }}
                max={8}
                addLabel="Add another adult"
                onChange={(rows) => form.setData('adults', rows)}
                render={(row, set, i) => (
                    <>
                        <label className="text-sm">
                            Name
                            <input
                                aria-label={`Adult ${i + 1} name`}
                                className={field}
                                value={row.name}
                                onChange={(e) => set({ ...row, name: e.target.value })}
                            />
                        </label>
                        <label className="text-sm">
                            Email (optional)
                            <input type="email" className={field} value={row.email ?? ''} onChange={(e) => set({ ...row, email: e.target.value })} />
                        </label>
                    </>
                )}
            />
            <InputError message={err.adults} />
            <label className="text-sm font-medium sm:w-40">
                Children
                <input inputMode="numeric" className={field} value={form.data.children} onChange={(e) => form.setData('children', e.target.value)} />
            </label>
            <Rows<Pet>
                legend="Pets"
                rows={form.data.pets}
                blank={{ type: '', details: '' }}
                max={6}
                addLabel="Add a pet"
                onChange={(rows) => form.setData('pets', rows)}
                render={(row, set) => (
                    <>
                        <label className="text-sm">
                            Type
                            <input
                                className={field}
                                placeholder="Dog, cat…"
                                value={row.type}
                                onChange={(e) => set({ ...row, type: e.target.value })}
                            />
                        </label>
                        <label className="text-sm">
                            Details
                            <input
                                className={field}
                                placeholder="Breed, size, indoor or outdoor"
                                value={row.details ?? ''}
                                onChange={(e) => set({ ...row, details: e.target.value })}
                            />
                        </label>
                    </>
                )}
            />
            <Rows<Job>
                legend="Work"
                rows={form.data.employment}
                blank={{ employer: '', role: '', since: '', contact: '' }}
                max={4}
                addLabel="Add a job"
                onChange={(rows) => form.setData('employment', rows)}
                render={(row, set) => (
                    <>
                        <label className="text-sm">
                            Employer
                            <input className={field} value={row.employer} onChange={(e) => set({ ...row, employer: e.target.value })} />
                        </label>
                        <label className="text-sm">
                            Role
                            <input className={field} value={row.role ?? ''} onChange={(e) => set({ ...row, role: e.target.value })} />
                        </label>
                        <label className="text-sm">
                            Since
                            <input type="date" className={field} value={row.since ?? ''} onChange={(e) => set({ ...row, since: e.target.value })} />
                        </label>
                        <label className="text-sm">
                            Contact for a reference
                            <input className={field} value={row.contact ?? ''} onChange={(e) => set({ ...row, contact: e.target.value })} />
                        </label>
                    </>
                )}
            />
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="text-sm font-medium">
                    Household income per week, before tax ($)
                    <input
                        inputMode="numeric"
                        className={field}
                        value={form.data.income_per_week}
                        onChange={(e) => form.setData('income_per_week', e.target.value)}
                    />
                    <InputError message={err.income_per_week} />
                </label>
                <label className="text-sm font-medium">
                    Other income (optional)
                    <input
                        className={field}
                        placeholder="For example Centrelink, savings"
                        value={form.data.other_income}
                        onChange={(e) => form.setData('other_income', e.target.value)}
                    />
                </label>
            </div>
            <Rows<Home>
                legend="Where you've rented before"
                rows={form.data.history}
                blank={{ address: '', from: '', to: '', rent_per_week: '', reference_name: '', reference_contact: '' }}
                max={6}
                addLabel="Add a past home"
                onChange={(rows) => form.setData('history', rows)}
                render={(row, set) => (
                    <>
                        <label className="text-sm sm:col-span-2">
                            Address
                            <input className={field} value={row.address} onChange={(e) => set({ ...row, address: e.target.value })} />
                        </label>
                        <label className="text-sm">
                            From
                            <input type="date" className={field} value={row.from ?? ''} onChange={(e) => set({ ...row, from: e.target.value })} />
                        </label>
                        <label className="text-sm">
                            To
                            <input type="date" className={field} value={row.to ?? ''} onChange={(e) => set({ ...row, to: e.target.value })} />
                        </label>
                        <label className="text-sm">
                            Agent or landlord
                            <input
                                className={field}
                                value={row.reference_name ?? ''}
                                onChange={(e) => set({ ...row, reference_name: e.target.value })}
                            />
                        </label>
                        <label className="text-sm">
                            Their phone or email
                            <input
                                className={field}
                                value={row.reference_contact ?? ''}
                                onChange={(e) => set({ ...row, reference_contact: e.target.value })}
                            />
                        </label>
                    </>
                )}
            />
            <label className="text-sm font-medium">
                About you (optional)
                <textarea rows={3} className={field} value={form.data.about} onChange={(e) => form.setData('about', e.target.value)} />
            </label>
            {firstError && <InputError message={`Please check the lists above: ${firstError}`} />}
            <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-11 w-fit rounded-full px-5 font-semibold text-white">
                Save my details
            </button>
        </form>
    );
}

function Documents({ applicant, kinds }: { applicant: NonNullable<RenterProps['applicant']>; kinds: Record<string, string> }) {
    const [key, setKey] = useState(0);
    const upload = useForm<{ file: File | null; kind: string }>({ file: null, kind: 'payslip' });

    return (
        <div className="grid gap-3">
            {applicant.documents.length > 0 && (
                <ul className="divide-brand-line divide-y text-sm">
                    {applicant.documents.map((d) => (
                        <li key={d.id} className="flex items-center justify-between gap-2 py-2">
                            <a href={`/renter/documents/${d.id}`} className="underline">
                                {d.label}: {d.name}
                            </a>
                            <button
                                type="button"
                                aria-label={`Remove ${d.name}`}
                                onClick={() => router.delete(`/renter/documents/${d.id}`, { preserveScroll: true })}
                                className="p-2"
                            >
                                <Trash2 className="size-4" aria-hidden />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    upload.post('/renter/documents', { preserveScroll: true, forceFormData: true, onSuccess: () => setKey((k) => k + 1) });
                }}
            >
                <label className="text-sm font-medium">
                    What it is
                    <select className={field} value={upload.data.kind} onChange={(e) => upload.setData('kind', e.target.value)}>
                        {Object.entries(kinds).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="text-sm font-medium">
                    File
                    <input key={key} type="file" className={field} onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)} />
                </label>
                <button type="submit" disabled={upload.processing} className={small}>
                    Add
                </button>
            </form>
            <InputError message={upload.errors.file ?? upload.errors.kind} />
            <p className="text-brand-muted text-sm">
                Stored encrypted. Only homes you apply for can see the ones you choose, and they're deleted 90 days after a decision.
            </p>
        </div>
    );
}

function Apply({ listing, applicant }: { listing: NonNullable<RenterProps['listing']>; applicant: NonNullable<RenterProps['applicant']> }) {
    const form = useForm({
        move_in_on: listing.available_from ?? '',
        lease_months: '12',
        rent_per_week: String(listing.rent_per_week ?? ''),
        message: '',
        document_ids: applicant.documents.map((d) => d.id),
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`/property/${listing.slug}/apply`, { preserveScroll: true });
    };
    const err = form.errors as Record<string, string | undefined>;

    if (listing.applied) {
        return (
            <p className="flex items-center gap-2">
                <CheckCircle2 className="text-brand-green size-5" aria-hidden /> You've applied for this home. We'll email you when there's news.
            </p>
        );
    }

    return (
        <form onSubmit={submit} className="grid gap-3 sm:grid-cols-3">
            <label className="text-sm font-medium">
                Move in from
                <input type="date" className={field} value={form.data.move_in_on} onChange={(e) => form.setData('move_in_on', e.target.value)} />
                <InputError message={err.move_in_on} />
            </label>
            <label className="text-sm font-medium">
                Lease length
                <select className={field} value={form.data.lease_months} onChange={(e) => form.setData('lease_months', e.target.value)}>
                    {[3, 6, 12, 18, 24, 36].map((m) => (
                        <option key={m} value={m}>
                            {m} months
                        </option>
                    ))}
                </select>
            </label>
            <label className="text-sm font-medium">
                Rent per week ($)
                <input
                    inputMode="numeric"
                    className={field}
                    value={form.data.rent_per_week}
                    onChange={(e) => form.setData('rent_per_week', e.target.value)}
                />
            </label>
            <label className="text-sm font-medium sm:col-span-3">
                A note to the {listing.price ? 'agent or landlord' : 'landlord'} (optional)
                <textarea rows={3} className={field} value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} />
            </label>
            {applicant.documents.length > 0 && (
                <fieldset className="sm:col-span-3">
                    <legend className="text-sm font-medium">Documents to include</legend>
                    {applicant.documents.map((d) => (
                        <label key={d.id} className="mt-1 flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.document_ids.includes(d.id)}
                                onChange={(e) =>
                                    form.setData(
                                        'document_ids',
                                        e.target.checked ? [...form.data.document_ids, d.id] : form.data.document_ids.filter((x) => x !== d.id),
                                    )
                                }
                            />
                            {d.label}: {d.name}
                        </label>
                    ))}
                </fieldset>
            )}
            <InputError message={err.profile ?? err.listing} className="sm:col-span-3" />
            <button
                type="submit"
                disabled={form.processing || applicant.missing.length > 0}
                className="bg-brand-ink min-h-11 w-fit rounded-full px-5 font-semibold text-white disabled:opacity-50 sm:col-span-3"
            >
                Send my application
            </button>
            {applicant.missing.length > 0 && <p className="text-sm sm:col-span-3">Before you apply, add {applicant.missing.join(', ')}.</p>}
        </form>
    );
}

/** Online rental applications (Sprint 17.3): one saved application, used for any rental home. */
export default function RenterApplication({ listing, signed_in, pending_email, applicant, kinds }: RenterProps) {
    const { flash } = usePage<SharedData>().props;

    return (
        <StorefrontLayout title={listing ? `Apply for ${listing.address}` : 'My rental application'}>
            <div className="mx-auto grid max-w-3xl gap-5 px-4 py-8 sm:px-6">
                <h1 className="text-3xl font-bold">{listing ? `Apply for ${listing.address}` : 'My rental application'}</h1>
                {listing && (
                    <p className="text-brand-muted -mt-3">
                        {listing.price}
                        {listing.beds !== null ? ` · ${listing.beds} bed` : ''}
                        {listing.baths !== null ? ` · ${listing.baths} bath` : ''}
                    </p>
                )}
                {typeof flash.status === 'string' && (
                    <p role="status" className="bg-tone-green-bg text-tone-green-fg rounded-xl p-4">
                        {flash.status}
                    </p>
                )}
                {!signed_in || !applicant ? (
                    <SignIn pendingEmail={pending_email} />
                ) : (
                    <>
                        <p className="text-sm">
                            Signed in as {applicant.email}.{' '}
                            <button type="button" className="underline" onClick={() => router.post('/renter/sign-out')}>
                                Sign out
                            </button>
                        </p>
                        {listing && (
                            <section className={card} aria-labelledby="apply-title">
                                <h2 id="apply-title" className="text-lg font-semibold">
                                    Your application for this home
                                </h2>
                                <div className="mt-3">
                                    <Apply listing={listing} applicant={applicant} />
                                </div>
                            </section>
                        )}
                        <section className={card} aria-labelledby="details-title">
                            <h2 id="details-title" className="text-lg font-semibold">
                                Your details
                            </h2>
                            <p className="text-brand-muted mb-3 text-sm">Saved for every home you apply for. Update them any time.</p>
                            <ProfileForm applicant={applicant} />
                        </section>
                        <section className={card} aria-labelledby="id-title">
                            <h2 id="id-title" className="text-lg font-semibold">
                                Your ID
                            </h2>
                            {applicant.id_verified ? (
                                <p className="mt-2 flex items-center gap-2">
                                    <CheckCircle2 className="text-brand-green size-5" aria-hidden /> Verified. Agents and landlords see that, never
                                    your ID.
                                </p>
                            ) : applicant.id_check_available ? (
                                <>
                                    <p className="mt-1 text-sm">
                                        A quick check of your driver licence or passport against government records. Verified applicants are easier to
                                        approve.
                                    </p>
                                    <button type="button" className={`${small} mt-3`} onClick={() => router.post('/renter/id-check')}>
                                        Verify my ID
                                    </button>
                                </>
                            ) : (
                                <p className="text-brand-muted mt-1 text-sm">ID checks are coming soon. You can still apply.</p>
                            )}
                        </section>
                        <section className={card} aria-labelledby="docs-title">
                            <h2 id="docs-title" className="text-lg font-semibold">
                                Documents
                            </h2>
                            <p className="text-brand-muted mb-3 text-sm">
                                Payslips, bank statements or references help. Never upload your licence or passport here.
                            </p>
                            <Documents applicant={applicant} kinds={kinds} />
                        </section>
                        {applicant.applications.length > 0 && (
                            <section className={card} aria-labelledby="apps-title">
                                <h2 id="apps-title" className="text-lg font-semibold">
                                    Your applications
                                </h2>
                                <ul className="divide-brand-line mt-2 divide-y text-sm">
                                    {applicant.applications.map((a) => (
                                        <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                            <span>
                                                {a.address} · <span className="font-medium">{a.label}</span>
                                            </span>
                                            {a.can_withdraw && (
                                                <button
                                                    type="button"
                                                    className="underline"
                                                    onClick={() => router.post(`/renter/applications/${a.id}/withdraw`, {}, { preserveScroll: true })}
                                                >
                                                    Withdraw
                                                </button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </>
                )}
            </div>
        </StorefrontLayout>
    );
}
