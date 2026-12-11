import StorefrontLayout from '@/layouts/storefront-layout';

const sections: { title: string; points: string[] }[] = [
    {
        title: 'Deposits and bank details',
        points: [
            'Never pay a deposit to bank details sent in an email, text or chat message, even if it looks like it’s from your conveyancer or agent.',
            'Before you pay, call your conveyancer on a number you already know, not one in the message, and read the details back to them.',
            'SoldSolo never asks you for bank details or payment in a message.',
            'If you’ve paid money to the wrong account, call your bank straight away, then report it to ReportCyber (cyber.gov.au) and Scamwatch (scamwatch.gov.au).',
        ],
    },
    {
        title: 'For sellers: fake buyers',
        points: [
            'Be careful with buyers who are overseas, won’t inspect, or are in a hurry to “secure” the home with an unusual payment.',
            'Ask buyers to verify their ID before you share contract documents or accept an offer. SoldSolo shows you when a buyer is verified.',
            'SoldSolo warns you when something about a buyer looks unusual. It’s a warning to check, not proof of a scam.',
            'Never send money back to a buyer who says they’ve “overpaid”.',
        ],
    },
    {
        title: 'For buyers: fake listings and sellers',
        points: [
            'Inspect the home in person, or have someone you trust do it, before you pay anything.',
            'Be wary of prices far below others nearby, and sellers who can’t show you the home.',
            'Use the report button on any listing that doesn’t look right.',
        ],
    },
    {
        title: 'For renters: fake landlords',
        points: [
            'Don’t pay a holding deposit or bond before you’ve inspected the home and signed a lease.',
            'In most states, bonds are lodged with a government bond authority. Ask for the lodgement receipt.',
            'Only share ID documents through a secure check, never by email. SoldSolo’s ID check keeps only the result.',
        ],
    },
];

/** Scam advice for sellers, buyers and renters (Sprint 17.6). */
export default function Safety() {
    return (
        <StorefrontLayout title="Staying safe from scams">
            <section className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <h1 className="text-4xl font-bold tracking-tight">Staying safe from scams</h1>
                <p className="text-brand-muted mt-3 text-lg">Property scams usually aim for the deposit. A few habits stop almost all of them.</p>
                {sections.map((s) => (
                    <section key={s.title} className="mt-8" aria-labelledby={s.title}>
                        <h2 id={s.title} className="text-2xl font-semibold">
                            {s.title}
                        </h2>
                        <ul className="mt-3 list-disc space-y-2 pl-5">
                            {s.points.map((p) => (
                                <li key={p}>{p}</li>
                            ))}
                        </ul>
                    </section>
                ))}
                <p className="bg-brand-cream mt-10 rounded-xl p-4">
                    Seen something that isn’t right on SoldSolo? Use the report button on the listing, message or profile, and our trust team will
                    look at it.
                </p>
            </section>
        </StorefrontLayout>
    );
}
