import { Link, router, useForm } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { AgencyCard, type AgencyCardData } from '@/components/soldly/agency-card';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

type Hours = [string, string] | null;

interface Ranked extends AgencyCardData {
    price: string;
    distance: number;
    score: number;
    parts: Record<string, number>;
    hours: Record<string, Hours> | null;
}

interface HelpIndexProps {
    area: 'seller' | 'buyer';
    properties: { key: string; label: string; assisted: boolean }[];
    tasks: { value: string; label: string; help: string; scheduled: boolean }[];
    chosen: { task: string; property: string };
    shortlist: { top: Ranked[]; more: Ranked[]; included: boolean; why: string } | null;
    mobile: string;
    jobs: { id: number; label: string; address: string; agency: string | null; when: string | null; status: string }[];
    fee_percent: number;
    /** The seller's listings on an agency's storefront (Sprint 24.3). */
    agency_listings?: { address: string; agency: string | null; phone?: string | null; email?: string | null }[];
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2 outline-none focus-visible:ring-2';
const partNames: Record<string, string> = {
    distance: 'Distance',
    rating: 'Rating',
    response: 'Answers jobs',
    completion: 'Finishes jobs',
    price: 'Price',
};

function BookForm({
    agency,
    task,
    property,
    scheduled,
    mobile,
    onClose,
}: {
    agency: Ranked;
    task: string;
    property: string;
    scheduled: boolean;
    mobile: string;
    onClose: () => void;
}) {
    const form = useForm({ task, property, agency_id: agency.id, scheduled_for: '', due_by: '', notes: '', mobile, agree: false as boolean });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post('/get-help/tasks');
    };

    return (
        <form onSubmit={submit} className="border-brand-line mt-2 grid gap-3 rounded-xl border p-3" aria-label={`Book ${agency.name}`}>
            {scheduled ? (
                <label className="text-sm font-medium">
                    Date and time
                    <input
                        type="datetime-local"
                        className={field}
                        value={form.data.scheduled_for}
                        onChange={(e) => form.setData('scheduled_for', e.target.value)}
                        required
                    />
                    <InputError message={form.errors.scheduled_for} />
                </label>
            ) : (
                <label className="text-sm font-medium">
                    Done by (optional)
                    <input type="date" className={field} value={form.data.due_by} onChange={(e) => form.setData('due_by', e.target.value)} />
                    <InputError message={form.errors.due_by} />
                </label>
            )}
            <label className="text-sm font-medium">
                Your mobile
                <input
                    type="tel"
                    autoComplete="tel"
                    className={field}
                    value={form.data.mobile}
                    onChange={(e) => form.setData('mobile', e.target.value)}
                    required
                />
                <InputError message={form.errors.mobile} />
            </label>
            <label className="text-sm font-medium">
                Anything the agent should know (optional)
                <textarea
                    className={field}
                    rows={3}
                    maxLength={1000}
                    value={form.data.notes}
                    onChange={(e) => form.setData('notes', e.target.value)}
                />
            </label>
            <label className="flex items-start gap-2 text-sm">
                <input type="checkbox" className="mt-1" checked={form.data.agree} onChange={(e) => form.setData('agree', e.target.checked)} />
                <span>
                    I agree to how Get Help works: my card is saved now and charged only when I confirm the job is done. Cancelling is free until 24
                    hours before; after that half the price is charged. The agency only sees what it needs for this job, and only while it is on.
                </span>
            </label>
            <InputError message={form.errors.agree} />
            <InputError message={form.errors.agency_id} />
            <div className="flex gap-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white disabled:opacity-60"
                >
                    Book {agency.name}
                </button>
                <button type="button" onClick={onClose} className="border-brand-line rounded-xl border px-4 py-2">
                    Not now
                </button>
            </div>
        </form>
    );
}

function AgencyChoice({
    agency,
    task,
    property,
    scheduled,
    mobile,
}: {
    agency: Ranked;
    task: string;
    property: string;
    scheduled: boolean;
    mobile: string;
}) {
    const [open, setOpen] = useState(false);

    return (
        <AgencyCard agency={agency} highlight={agency.price}>
            <p className="text-brand-muted text-sm">
                {agency.distance} km away · score {agency.score} out of 100
            </p>
            <details className="text-sm">
                <summary className="cursor-pointer">How this score is made up</summary>
                <ul className="mt-1 grid gap-0.5">
                    {Object.entries(agency.parts).map(([k, v]) => (
                        <li key={k}>
                            {partNames[k] ?? k}: {v}
                        </li>
                    ))}
                </ul>
            </details>
            {open ? (
                <BookForm agency={agency} task={task} property={property} scheduled={scheduled} mobile={mobile} onClose={() => setOpen(false)} />
            ) : (
                <button type="button" onClick={() => setOpen(true)} className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                    Choose {agency.name}
                </button>
            )}
        </AgencyCard>
    );
}

/** Get Help: pick a task and a property, see the top three local agencies and why, and book one. */
export default function HelpIndex({ area, properties, tasks, chosen, shortlist, mobile, jobs, fee_percent, agency_listings = [] }: HelpIndexProps) {
    const [task, setTask] = useState(chosen.task || tasks[0]?.value || '');
    const [property, setProperty] = useState(chosen.property || properties[0]?.key || '');
    const [more, setMore] = useState(false);
    const current = tasks.find((t) => t.value === (chosen.task || task));
    const find: FormEventHandler = (e) => {
        e.preventDefault();
        router.get('/get-help', { task, property }, { preserveScroll: true });
    };

    return (
        <BackOfficeShell area={area} title="Get help from an agent">
            <PageHeader
                title="Get help from an agent"
                description={`Pay a licensed local agent for one job, at a fixed price you see first. You pay only when the job is done. SoldSolo takes ${fee_percent}% from the agency, not from you.`}
            />
            <FlashStatus />
            <SectionCard title="What do you need?">
                {properties.length === 0 && agency_listings.length > 0 ? (
                    <div className="grid gap-2">
                        {agency_listings.map((l) => (
                            <p key={l.address}>
                                {l.address} is on {l.agency ?? 'an agency'}&apos;s storefront, so {l.agency ?? 'that agency'} looks after your sale.
                                Ask them for any help you need
                                {l.phone && (
                                    <>
                                        {' '}
                                        on{' '}
                                        <a href={`tel:${l.phone.replace(/\s/g, '')}`} className="underline">
                                            {l.phone}
                                        </a>
                                    </>
                                )}
                                {l.email && (
                                    <>
                                        {' '}
                                        or at{' '}
                                        <a href={`mailto:${l.email}`} className="underline">
                                            {l.email}
                                        </a>
                                    </>
                                )}
                                .
                            </p>
                        ))}
                    </div>
                ) : properties.length === 0 ? (
                    <p>
                        Get help works with your listing or a price estimate.{' '}
                        <Link href="/estimate" className="underline">
                            Get a free price estimate
                        </Link>{' '}
                        or{' '}
                        <Link href="/estimate" className="underline">
                            start a listing
                        </Link>
                        .
                    </p>
                ) : (
                    <form onSubmit={find} className="grid gap-3 sm:grid-cols-2">
                        <label className="text-sm font-medium">
                            Task
                            <select className={field} value={task} onChange={(e) => setTask(e.target.value)}>
                                {tasks.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-sm font-medium">
                            Property
                            <select className={field} value={property} onChange={(e) => setProperty(e.target.value)}>
                                {properties.map((p) => (
                                    <option key={p.key} value={p.key}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <p className="text-brand-muted text-sm sm:col-span-2">{tasks.find((t) => t.value === task)?.help}</p>
                        <div>
                            <button type="submit" className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white">
                                Find local agents
                            </button>
                        </div>
                    </form>
                )}
            </SectionCard>

            {shortlist && current && (
                <SectionCard title={shortlist.top.length > 0 ? 'Your best matches' : 'No agencies yet'}>
                    {shortlist.top.length === 0 ? (
                        <p>No agencies near this property offer this task yet. Try another task, or check back soon.</p>
                    ) : (
                        <div className="grid gap-4">
                            {shortlist.included && (
                                <p className="bg-brand-mint rounded-xl p-3 text-sm">
                                    This task is included in your Assisted package. You won't be charged.
                                </p>
                            )}
                            <div className="grid gap-4 md:grid-cols-3">
                                {shortlist.top.map((a) => (
                                    <AgencyChoice
                                        key={a.id}
                                        agency={a}
                                        task={current.value}
                                        property={chosen.property}
                                        scheduled={current.scheduled}
                                        mobile={mobile}
                                    />
                                ))}
                            </div>
                            <details className="text-sm">
                                <summary className="cursor-pointer font-medium">Why these three?</summary>
                                <p className="mt-1">{shortlist.why}</p>
                            </details>
                            {shortlist.more.length > 0 && (
                                <div>
                                    <button type="button" className="underline" onClick={() => setMore(!more)} aria-expanded={more}>
                                        {more ? 'Hide other agencies' : `See ${shortlist.more.length} more`}
                                    </button>
                                    {more && (
                                        <div className="mt-3 grid gap-4 md:grid-cols-3">
                                            {shortlist.more.map((a) => (
                                                <AgencyChoice
                                                    key={a.id}
                                                    agency={a}
                                                    task={current.value}
                                                    property={chosen.property}
                                                    scheduled={current.scheduled}
                                                    mobile={mobile}
                                                />
                                            ))}
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    )}
                </SectionCard>
            )}

            {area === 'seller' && (
                <p className="text-sm">
                    Want an agency to take over the whole sale?{' '}
                    <Link href="/get-help/full-service" className="underline">
                        Change to full service
                    </Link>
                </p>
            )}
            <SectionCard title="Your jobs">
                {jobs.length === 0 ? (
                    <p className="text-brand-muted">No jobs yet.</p>
                ) : (
                    <ul className="divide-brand-line divide-y">
                        {jobs.map((j) => (
                            <li key={j.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span>
                                    <Link href={`/get-help/tasks/${j.id}`} className="font-medium underline">
                                        {j.label}
                                    </Link>{' '}
                                    <span className="text-brand-muted text-sm">
                                        {j.address}
                                        {j.agency ? ` · ${j.agency}` : ''}
                                        {j.when ? ` · ${j.when}` : ''}
                                    </span>
                                </span>
                                <span className="text-sm">{j.status}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
