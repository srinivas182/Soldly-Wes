import { CircleCheck } from 'lucide-react';

import PlatformLayout from '@/layouts/platform-layout';

interface AppraisalSentProps {
    sentTo: string[];
    /** "Match me with agents" (Sprint 29.5): the suburb and how many agents were told. */
    matched: { suburb: string; agents: number; chosen?: boolean } | null;
    places: number;
}

/** After an appraisal request on the main site (Sprints 29.3 and 29.5). */
export default function AppraisalSent({ sentTo, matched, places }: AppraisalSentProps) {
    return (
        <PlatformLayout title="Appraisal request sent">
            <section className="mx-auto max-w-2xl px-4 py-14 sm:px-6">
                <CircleCheck className="text-brand-green size-10" aria-hidden="true" />
                <h1 className="mt-4 text-3xl font-bold tracking-tight">Your request is on its way</h1>
                {matched ? (
                    <>
                        <p className="mt-4">
                            {matched.chosen
                                ? `We sent it to the ${matched.agents === 1 ? 'agent' : `${matched.agents} agents`} you chose in ${matched.suburb}. Nobody else sees it. `
                                : `We told ${matched.agents} ${matched.agents === 1 ? 'agent who covers' : 'agents who cover'} ${matched.suburb}. `}
                            {places === 1
                                ? 'The first to accept becomes your agent and will contact you.'
                                : `The first ${places} to accept get your details and will contact you.`}
                        </p>
                        <p className="mt-2">
                            {places === 1 ? "We'll email you when they accept." : "We'll email you as each one accepts."}{' '}
                            {matched.chosen
                                ? "If none of them accepts in time, we'll email you a link to choose more."
                                : "If nobody has within four business hours, we'll let you know."}
                        </p>
                    </>
                ) : (
                    <>
                        {sentTo.length > 0 && (
                            <>
                                <p className="mt-4">We sent it to:</p>
                                <ul className="mt-2 list-disc space-y-1 pl-6">
                                    {sentTo.map((name) => (
                                        <li key={name}>{name}</li>
                                    ))}
                                </ul>
                            </>
                        )}
                        <p className="mt-4">Agents usually reply within one business day. Only the agents listed here have your details.</p>
                    </>
                )}
                <div className="mt-8 flex flex-wrap gap-3">
                    <a href="/buy" className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-6 text-sm font-semibold text-white">
                        Look at homes for sale
                    </a>
                    <a href="/agents" className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-6 text-sm font-semibold">
                        Back to Find an agent
                    </a>
                </div>
            </section>
        </PlatformLayout>
    );
}
