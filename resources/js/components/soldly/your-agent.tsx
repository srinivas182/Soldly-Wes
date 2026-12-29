import { router } from '@inertiajs/react';
import { Mail, Phone, Search, UserRound } from 'lucide-react';
import { useState, type FormEvent } from 'react';

export type YourAgentData =
    | { state: 'connected'; name: string; agency: string; email: string; phone: string | null; since: string | null; canSwitch: boolean }
    | { state: 'finding'; suburb: string; asked: string | null }
    | { state: 'none'; suburb: string; asked: string | null };

const pill = 'border-brand-line inline-flex min-h-11 items-center gap-2 rounded-full border bg-white px-4 text-sm font-semibold';

/** "Your agent" on the private seller's home (Sprint 70.2): who helps them, how to reach them, one free switch. */
export function YourAgent({ agent, helpLinks }: { agent: YourAgentData | null; helpLinks?: { appraisal: string; estimate: string | null } }) {
    const [switching, setSwitching] = useState(false);
    const [reason, setReason] = useState('');

    if (agent === null || agent.state === 'none') {
        return (
            <section aria-labelledby="agent-title" className="border-brand-line mb-5 rounded-2xl border bg-white p-5">
                <h2 id="agent-title" className="text-lg font-bold">
                    Want an expert on your side?
                </h2>
                <p className="text-brand-muted mt-1 text-sm">
                    Keep selling yourself, and ask a verified local agent for help with the price, open homes or offers whenever you like.
                </p>
                <div className="mt-3 flex flex-wrap gap-2">
                    {helpLinks?.estimate && (
                        <a href={helpLinks.estimate} className={pill}>
                            Get a free price estimate
                        </a>
                    )}
                    {helpLinks && (
                        <a
                            href={helpLinks.appraisal}
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-white"
                        >
                            Ask a local agent
                        </a>
                    )}
                </div>
            </section>
        );
    }

    if (agent.state === 'finding') {
        return (
            <section aria-labelledby="agent-title" className="bg-brand-mint mb-5 flex items-start gap-3 rounded-2xl p-5">
                <Search className="text-brand-green mt-0.5 size-5 shrink-0" aria-hidden="true" />
                <div>
                    <h2 id="agent-title" className="font-bold">
                        We&rsquo;re finding you an agent in {agent.suburb}
                    </h2>
                    <p className="text-sm">
                        Verified local agents have your request. We&rsquo;ll email you as soon as one accepts, usually within a business day.
                    </p>
                </div>
            </section>
        );
    }

    const a = agent; // connected from here on
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post('/seller/agent/switch', { reason }, { preserveScroll: true, onSuccess: () => setSwitching(false) });
    };

    return (
        <section aria-labelledby="agent-title" className="border-brand-line mb-5 rounded-2xl border bg-white p-5">
            <div className="flex items-start gap-3">
                <span
                    className="bg-brand-mint text-brand-green inline-flex size-11 shrink-0 items-center justify-center rounded-full"
                    aria-hidden="true"
                >
                    <UserRound className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="text-brand-muted text-sm">Your agent</p>
                    <h2 id="agent-title" className="text-lg font-bold">
                        {a.name}, {a.agency}
                    </h2>
                    <p className="text-brand-muted text-sm">They have your details and will call you. You can reach them any time.</p>
                </div>
            </div>
            <div className="mt-3 flex flex-wrap gap-2">
                {a.phone && (
                    <a
                        href={`tel:${a.phone.replace(/\s/g, '')}`}
                        className="bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-4 text-sm font-semibold text-white"
                    >
                        <Phone className="size-4" aria-hidden="true" />
                        Call {a.phone}
                    </a>
                )}
                <a href={`mailto:${a.email}`} aria-label={`Email ${a.name}`} className={pill}>
                    <Mail className="size-4" aria-hidden="true" />
                    Email
                </a>
                {a.canSwitch && !switching && (
                    <button
                        type="button"
                        onClick={() => setSwitching(true)}
                        className="text-brand-muted inline-flex min-h-11 items-center px-2 text-sm underline"
                    >
                        Not the right fit? Switch agent
                    </button>
                )}
            </div>
            {switching && (
                <form onSubmit={submit} className="border-brand-line mt-4 space-y-2 border-t pt-4">
                    <p className="text-sm">
                        You can switch once, free. We&rsquo;ll tell {a.name} and offer your request to other verified agents near you.
                    </p>
                    <label htmlFor="switch-reason" className="block font-medium">
                        What wasn&rsquo;t right? <span className="text-brand-muted font-normal">(optional)</span>
                    </label>
                    <textarea
                        id="switch-reason"
                        rows={2}
                        maxLength={500}
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                        className="border-brand-line w-full rounded-xl border px-3 py-2"
                    />
                    <div className="flex gap-2">
                        <button
                            type="submit"
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold text-white"
                        >
                            Find me another agent
                        </button>
                        <button
                            type="button"
                            onClick={() => setSwitching(false)}
                            className="inline-flex min-h-11 items-center px-3 text-sm underline"
                        >
                            Keep {a.name}
                        </button>
                    </div>
                </form>
            )}
        </section>
    );
}
