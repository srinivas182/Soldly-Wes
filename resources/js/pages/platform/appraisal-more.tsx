import { useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { type AgentCardData } from '@/components/soldly/agent-card';
import { ChooseAgents } from '@/components/soldly/choose-agents';
import PlatformLayout from '@/layouts/platform-layout';

/** Sprint 71.6: the owner's link to choose more agents when the first ones didn't accept in time. */
export default function AppraisalMore({
    suburb,
    open,
    agents,
    max,
    action,
}: {
    suburb: string;
    open: boolean;
    agents: AgentCardData[];
    max: number;
    action: string;
}) {
    const form = useForm({ agents: [] as number[] });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(action);
    };

    return (
        <PlatformLayout title="Choose more agents">
            <section className="mx-auto max-w-3xl px-4 py-8 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight">Choose more agents</h1>
                {!open ? (
                    <p className="mt-4">This request has closed. You can make a new one from Find an agent.</p>
                ) : agents.length === 0 ? (
                    <p className="mt-4">Every agent who covers {suburb} already has your request. We'll email you when one accepts.</p>
                ) : (
                    <form onSubmit={submit} className="mt-4 space-y-4" noValidate>
                        <p>None of the agents you chose has accepted yet. Choose more and we'll send your request to them too.</p>
                        <ChooseAgents
                            agents={agents}
                            max={max}
                            chosen={form.data.agents}
                            onChange={(ids) => form.setData('agents', ids)}
                            legend={`More agents who cover ${suburb}`}
                        />
                        <InputError message={form.errors.agents} />
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-6 font-semibold text-white disabled:opacity-60"
                        >
                            Send to the agents I chose
                        </button>
                    </form>
                )}
            </section>
        </PlatformLayout>
    );
}
