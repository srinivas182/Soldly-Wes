import { Link, router, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { type TaskMessage, TaskMessages } from '@/components/soldly/task-messages';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type AreaKey } from '@/lib/navigation';

type Comparable = { address: string; price: string; sold: string };

interface JobProps {
    area: AreaKey;
    base: string;
    job: {
        id: number;
        type: string;
        stage: string | null;
        label: string;
        address: string;
        when: string | null;
        status: string;
        status_label: string;
        price: string;
        paid_by_soldly: boolean;
        includes: string;
        notes: string | null;
        seller: { name: string; mobile: string | null; email: string } | null;
        dispute: string | null;
        proof: Record<string, unknown> | null;
        done_note: string | null;
        links: { label: string; href: string }[];
    };
    checklist: { label: string; done: boolean }[];
    messages: TaskMessage[];
    can_message: boolean;
}

const input = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

function DoneForm({ job, base }: { job: JobProps['job']; base: string }) {
    const form = useForm<{
        note: string;
        groups: string;
        feedback: string;
        low: string;
        high: string;
        review: string;
        comparables: Comparable[];
        photo: File | null;
    }>({
        note: '',
        groups: '',
        feedback: '',
        low: '',
        high: '',
        review: '',
        comparables: [
            { address: '', price: '', sold: '' },
            { address: '', price: '', sold: '' },
            { address: '', price: '', sold: '' },
        ],
        photo: null,
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(`${base}/${job.id}/done`, { preserveScroll: true, forceFormData: job.type === 'signboard' });
    };
    const setComparable = (i: number, key: 'address' | 'price' | 'sold', value: string) =>
        form.setData(
            'comparables',
            form.data.comparables.map((c, n) => (n === i ? { ...c, [key]: value } : c)),
        );
    const hosting = job.type === 'host_open_home' || job.type === 'host_private';

    return (
        <form onSubmit={submit} className="grid gap-3" aria-label="Mark the job done">
            {hosting && (
                <>
                    <label className="text-sm font-medium">
                        How many groups came through?
                        <input
                            className={input}
                            inputMode="numeric"
                            value={form.data.groups}
                            onChange={(e) => form.setData('groups', e.target.value)}
                            required
                        />
                        <InputError message={form.errors.groups} />
                    </label>
                    <label className="text-sm font-medium">
                        Buyer feedback for the seller
                        <textarea
                            className={input}
                            rows={4}
                            value={form.data.feedback}
                            onChange={(e) => form.setData('feedback', e.target.value)}
                            required
                        />
                        <InputError message={form.errors.feedback} />
                    </label>
                </>
            )}
            {job.type === 'price_review' && (
                <>
                    <div className="grid grid-cols-2 gap-3">
                        <label className="text-sm font-medium">
                            Low ($)
                            <input
                                className={input}
                                inputMode="numeric"
                                value={form.data.low}
                                onChange={(e) => form.setData('low', e.target.value)}
                                required
                            />
                            <InputError message={form.errors.low} />
                        </label>
                        <label className="text-sm font-medium">
                            High ($)
                            <input
                                className={input}
                                inputMode="numeric"
                                value={form.data.high}
                                onChange={(e) => form.setData('high', e.target.value)}
                                required
                            />
                            <InputError message={form.errors.high} />
                        </label>
                    </div>
                    <label className="text-sm font-medium">
                        Your price review
                        <textarea
                            className={input}
                            rows={6}
                            value={form.data.review}
                            onChange={(e) => form.setData('review', e.target.value)}
                            required
                        />
                        <InputError message={form.errors.review} />
                    </label>
                    <fieldset className="grid gap-2">
                        <legend className="text-sm font-medium">Comparable sales (at least three)</legend>
                        {form.data.comparables.map((c, i) => (
                            <div key={i} className="grid gap-2 sm:grid-cols-3">
                                <input
                                    className={input}
                                    aria-label={`Sale ${i + 1} address`}
                                    placeholder="Address"
                                    value={c.address}
                                    onChange={(e) => setComparable(i, 'address', e.target.value)}
                                />
                                <input
                                    className={input}
                                    aria-label={`Sale ${i + 1} price`}
                                    placeholder="Price ($)"
                                    inputMode="numeric"
                                    value={c.price}
                                    onChange={(e) => setComparable(i, 'price', e.target.value)}
                                />
                                <input
                                    className={input}
                                    aria-label={`Sale ${i + 1} date sold`}
                                    type="date"
                                    value={c.sold}
                                    onChange={(e) => setComparable(i, 'sold', e.target.value)}
                                />
                            </div>
                        ))}
                        <div>
                            <button
                                type="button"
                                className="underline"
                                onClick={() => form.setData('comparables', [...form.data.comparables, { address: '', price: '', sold: '' }])}
                            >
                                Add another sale
                            </button>
                        </div>
                        <InputError message={form.errors.comparables} />
                    </fieldset>
                </>
            )}
            {job.type === 'signboard' && (
                <label className="text-sm font-medium">
                    Photo of the board {job.stage === 'remove' ? 'taken down' : 'up'}
                    <input
                        type="file"
                        accept="image/*"
                        className={input}
                        onChange={(e) => form.setData('photo', e.target.files?.[0] ?? null)}
                        required
                    />
                    <InputError message={form.errors.photo} />
                </label>
            )}
            {job.type === 'negotiate' && (
                <p className="text-sm">Mark it done once the contract is signed on SoldSolo. We check the signed contract is there.</p>
            )}
            <label className="text-sm font-medium">
                What was done
                <textarea
                    className={input}
                    rows={3}
                    maxLength={2000}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                    required
                />
                <InputError message={form.errors.note} />
            </label>
            <InputError message={(form.errors as Record<string, string>).job} />
            <div>
                <button
                    type="submit"
                    disabled={form.processing}
                    className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white disabled:opacity-60"
                >
                    Mark done
                </button>
            </div>
            <InputError message={(form.errors as Record<string, string | undefined>).job} className="mt-2" />
        </form>
    );
}

/** One Get Help job: the seller, where to do the work, the checklist, messages and marking it done. */
export default function HelpJob({ area, base, job, checklist, messages, can_message }: JobProps) {
    const cancel = useForm({ reason: '' });
    const toggle = (i: number) => {
        const done = checklist.map((c, n) => (n === i ? !c.done : c.done)).flatMap((d, n) => (d ? [n] : []));
        router.put(`${base}/${job.id}/checklist`, { done }, { preserveScroll: true });
    };

    return (
        <BackOfficeShell area={area} title={job.label}>
            <PageHeader title={job.label} description={`${job.address}${job.when ? ` · ${job.when}` : ''}`} />
            <FlashStatus />
            <p>
                <Link href={base} className="underline">
                    All jobs
                </Link>
            </p>
            <SectionCard title={`Status: ${job.status_label}`}>
                <div className="grid gap-2 text-sm">
                    <p>
                        {job.price}
                        {job.paid_by_soldly ? ' · paid by SoldSolo on your monthly statement' : ' · paid by the seller when they confirm'}
                    </p>
                    <p>Included: {job.includes}</p>
                    {job.notes && <p>Seller's note: {job.notes}</p>}
                    {job.seller && (
                        <p>
                            Seller: {job.seller.name} ·{' '}
                            <a href={`tel:${job.seller.mobile ?? ''}`} className="underline">
                                {job.seller.mobile}
                            </a>{' '}
                            ·{' '}
                            <a href={`mailto:${job.seller.email}`} className="underline">
                                {job.seller.email}
                            </a>
                        </p>
                    )}
                    {job.dispute && (
                        <p className="rounded-xl bg-amber-50 p-3">
                            The seller raised a problem: “{job.dispute}”. The SoldSolo team is looking at it.
                        </p>
                    )}
                    {job.done_note && <p>Your note: {job.done_note}</p>}
                </div>
            </SectionCard>
            {job.links.length > 0 && (
                <SectionCard title="Do the work on SoldSolo">
                    <p className="text-brand-muted mb-2 text-sm">
                        You can use these while the job is booked. Everything you do is recorded under your name.
                    </p>
                    <ul className="grid gap-1">
                        {job.links.map((l) => (
                            <li key={l.href}>
                                <Link href={l.href} className="underline">
                                    {l.label}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            {checklist.length > 0 && (
                <SectionCard title="Checklist">
                    <ul className="grid gap-2">
                        {checklist.map((c, i) => (
                            <li key={c.label}>
                                <label className="flex items-center gap-2 text-sm">
                                    <input type="checkbox" checked={c.done} disabled={job.status !== 'booked'} onChange={() => toggle(i)} />
                                    {c.label}
                                </label>
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}
            {job.status === 'booked' && (
                <SectionCard title="Mark it done">
                    <DoneForm job={job} base={base} />
                </SectionCard>
            )}
            <SectionCard title="Messages with the seller">
                <TaskMessages messages={messages} url={`${base}/${job.id}/messages`} canSend={can_message} mine="agency" />
            </SectionCard>
            {['accepted', 'agreement_sent', 'booked', 'approve'].includes(job.status) && job.type !== 'signboard' && (
                <SectionCard title="Can't do it any more?">
                    <form
                        className="grid gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            cancel.post(`${base}/${job.id}/cancel`, { preserveScroll: true });
                        }}
                    >
                        <p className="text-sm">The seller gets a full refund, and it counts against your ranking.</p>
                        <label className="text-sm font-medium">
                            Why?
                            <input
                                className={input}
                                value={cancel.data.reason}
                                maxLength={300}
                                onChange={(e) => cancel.setData('reason', e.target.value)}
                                required
                            />
                        </label>
                        <div>
                            <button type="submit" className="border-brand-line rounded-xl border px-4 py-2">
                                Cancel the job
                            </button>
                        </div>
                    </form>
                </SectionCard>
            )}
        </BackOfficeShell>
    );
}
