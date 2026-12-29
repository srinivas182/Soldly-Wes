import PlatformLayout from '@/layouts/platform-layout';

export interface MoveProps {
    systems: string[];
    crms: string[];
}

const steps = [
    { title: 'Tell us where from', body: 'Choose your current system when you sign up, or later from your back office.' },
    {
        title: 'Bring your data',
        body: 'Upload your exports: contacts, listings, open-home and enquiry history. Each column is matched for you, and anything uncertain is asked, not guessed.',
    },
    {
        title: 'Check, then go live',
        body: 'Every record is read back and checked against your file before anything goes live. If a file can’t be brought in whole, nothing from it is.',
    },
];

/** Moving to SoldSolo, free (Sprint 36.3, describing what Sprint 34 built). */
export default function Move({ systems, crms }: MoveProps) {
    return (
        <PlatformLayout title="Move to SoldSolo free">
            <section className="mx-auto max-w-5xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight sm:text-5xl">Move to SoldSolo free</h1>
                <p className="text-brand-muted mt-4 max-w-2xl text-lg">
                    Bring your contacts, listings and history from your current system, in three screens, during your free trial. No project fee and
                    no waiting weeks.
                </p>
                <p className="mt-3 max-w-2xl text-lg">
                    For agencies and solo agents alike. Leaving an agency to work in your own name? Bring your own contacts and listings the same way.
                </p>
                <p className="mt-6 text-sm font-semibold">Moving from</p>
                <ul className="mt-2 flex flex-wrap gap-2 text-sm">
                    {systems.map((s) => (
                        <li key={s} className="border-brand-line rounded-full border bg-white px-3 py-1.5">
                            {s}
                        </li>
                    ))}
                    <li className="border-brand-line rounded-full border bg-white px-3 py-1.5">or any spreadsheet or export</li>
                </ul>

                <h2 className="mt-12 text-2xl font-bold">How it works</h2>
                <ol className="mt-4 grid gap-4 md:grid-cols-3">
                    {steps.map((s, i) => (
                        <li key={s.title} className="border-brand-line rounded-2xl border bg-white p-5">
                            <p className="text-brand-green text-sm font-bold">Step {i + 1}</p>
                            <p className="mt-1 font-semibold">{s.title}</p>
                            <p className="text-brand-muted mt-1 text-sm leading-relaxed">{s.body}</p>
                        </li>
                    ))}
                </ol>

                <div className="mt-12 grid gap-4 md:grid-cols-2">
                    <div className="border-brand-line rounded-2xl border bg-white p-6">
                        <h2 className="text-xl font-bold">Or we do it for you</h2>
                        <p className="text-brand-muted mt-2">
                            Ask SoldSolo’s team to do the move. You give them access to the move steps only, for 7 days, and can end it at any time
                            with one button.
                        </p>
                    </div>
                    {crms.length > 0 && (
                        <div className="border-brand-line rounded-2xl border bg-white p-6">
                            <h2 className="text-xl font-bold">Keep both in step while you switch</h2>
                            <p className="text-brand-muted mt-2">
                                If you have an API key for {crms.length > 1 ? `${crms.slice(0, -1).join(', ')} or ${crms[crms.length - 1]}` : crms[0]}
                                , connect it and changes flow both ways until you’re ready.
                            </p>
                        </div>
                    )}
                </div>

                <div className="bg-brand-ink mt-12 rounded-2xl p-8 text-white">
                    <h2 className="text-2xl font-bold">Try it with your own data</h2>
                    <p className="mt-2 text-white/75">Start a free trial and choose where you’re moving from.</p>
                    <div className="mt-5 flex flex-wrap gap-3">
                        <a
                            href="/agencies/join"
                            className="text-brand-ink inline-flex min-h-11 items-center rounded-full bg-white px-6 font-semibold"
                        >
                            Start an agency trial
                        </a>
                        <a
                            href="/solo-agents/join"
                            className="inline-flex min-h-11 items-center rounded-full border border-white/55 px-6 font-semibold"
                        >
                            Start a solo agent trial
                        </a>
                    </div>
                </div>
            </section>
        </PlatformLayout>
    );
}
