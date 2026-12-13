import { CircleCheck } from 'lucide-react';

import PlatformLayout from '@/layouts/platform-layout';

/** After an appraisal request on the main site (Sprint 29.3). */
export default function AppraisalSent({ sentTo }: { sentTo: string[] }) {
    return (
        <PlatformLayout title="Appraisal request sent">
            <section className="mx-auto max-w-2xl px-4 py-14 sm:px-6">
                <CircleCheck className="text-brand-green size-10" aria-hidden="true" />
                <h1 className="mt-4 text-3xl font-bold tracking-tight">Your request is on its way</h1>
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
