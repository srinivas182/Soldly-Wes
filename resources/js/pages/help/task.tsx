import { Link, router, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { AgencyCard, type AgencyCardData } from '@/components/soldly/agency-card';
import { FlashStatus } from '@/components/soldly/flash-status';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';

interface TaskProps {
    task: {
        id: number;
        label: string;
        address: string;
        when: string | null;
        status: string;
        status_label: string;
        price: string;
        charged: string | null;
        agency: AgencyCardData | null;
        waiting_for: string | null;
        waiting_until: string | null;
        sign_url: string | null;
        agreement_wait: string | null;
        done_note: string | null;
        can_cancel: boolean;
        late_cancel: boolean;
        needs_card: boolean;
    };
}

const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-xl border bg-white px-3 py-2 outline-none focus-visible:ring-2';

/** One Get Help job, from request to confirmed. */
export default function HelpTaskPage({ task }: TaskProps) {
    const cancel = useForm({ reason: '' });
    const submitCancel: FormEventHandler = (e) => {
        e.preventDefault();
        cancel.post(`/get-help/tasks/${task.id}/cancel`, { preserveScroll: true });
    };

    return (
        <BackOfficeShell area="seller" title={task.label}>
            <PageHeader title={task.label} description={`${task.address}${task.when ? ` · ${task.when}` : ''}`} />
            <FlashStatus />
            <SectionCard title={`Status: ${task.status_label}`}>
                <div className="grid gap-3">
                    <p>
                        Price: <strong>{task.price}</strong>
                        {task.charged && <> · Charged so far: {task.charged}</>}
                    </p>
                    {task.needs_card && (
                        <div>
                            <p>
                                {task.status === 'payment_failed'
                                    ? "Your card didn't go through. Add another card to pay for this job."
                                    : 'Add your card to send the job to the agency. It is only charged when you confirm the job is done.'}
                            </p>
                            <button
                                type="button"
                                className="bg-brand-green mt-2 rounded-xl px-4 py-2 font-semibold text-white"
                                onClick={() => router.post(`/get-help/tasks/${task.id}/card`)}
                            >
                                Add a card
                            </button>
                        </div>
                    )}
                    {task.waiting_for && (
                        <p>
                            Waiting for {task.waiting_for} to accept{task.waiting_until ? `, by ${task.waiting_until}` : ''}. If they can't, we ask
                            the next agency.
                        </p>
                    )}
                    {task.agreement_wait && (
                        <p>We'll send the task agreement to sign on {task.agreement_wait}, after you've had time to read the guide we emailed you.</p>
                    )}
                    {task.sign_url && (
                        <p>
                            <a href={task.sign_url} className="bg-brand-green inline-block rounded-xl px-4 py-2 font-semibold text-white">
                                Sign the task agreement
                            </a>
                        </p>
                    )}
                    {task.status === 'done' && (
                        <div className="grid gap-2">
                            <p>The agency says the job is done{task.done_note ? `: ${task.done_note}` : '.'}</p>
                            <p className="text-brand-muted text-sm">
                                If something is wrong, contact us before you confirm. Otherwise it is confirmed automatically after 48 hours.
                            </p>
                            <div>
                                <button
                                    type="button"
                                    className="bg-brand-green rounded-xl px-4 py-2 font-semibold text-white"
                                    onClick={() => router.post(`/get-help/tasks/${task.id}/confirm`, {}, { preserveScroll: true })}
                                >
                                    Confirm it was done
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </SectionCard>

            {task.agency && (
                <SectionCard title="Your agency">
                    <AgencyCard agency={task.agency} />
                </SectionCard>
            )}

            {task.can_cancel && (
                <SectionCard title="Cancel this job">
                    <form onSubmit={submitCancel} className="grid gap-2">
                        {task.late_cancel && <p className="text-sm">The job is less than 24 hours away, so half the price will be charged.</p>}
                        <label className="text-sm font-medium">
                            Why are you cancelling?
                            <input
                                className={field}
                                value={cancel.data.reason}
                                maxLength={300}
                                onChange={(e) => cancel.setData('reason', e.target.value)}
                                required
                            />
                        </label>
                        <InputError message={cancel.errors.reason} />
                        <div>
                            <button type="submit" disabled={cancel.processing} className="border-brand-line rounded-xl border px-4 py-2">
                                Cancel the job
                            </button>
                        </div>
                    </form>
                </SectionCard>
            )}
            <p>
                <Link href="/get-help" className="underline">
                    Back to Get Help
                </Link>
            </p>
        </BackOfficeShell>
    );
}
