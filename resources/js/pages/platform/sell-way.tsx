import { Rich } from '@/components/soldly/listed-on';
import { PackageCards, type SellerPackageData } from '@/components/soldly/price-cards';
import PlatformLayout from '@/layouts/platform-layout';

interface SellWayProps {
    way: 'privately' | 'assisted' | 'agent';
    packages: SellerPackageData[];
    tasks: { key: string; label: string; help: string }[];
    houseUrl: string;
}

const copy = {
    privately: {
        title: 'Sell your home yourself',
        lead: 'You run the sale with our tools: your listing on realestate.com.au, Domain and more, open homes, offers and the paperwork, step by step.',
        steps: [
            'Get a free price estimate',
            'Build your listing with the AI Listing Studio',
            'Choose a package and go live',
            'Take bookings and offers online',
            'Sign with your conveyancer',
        ],
    },
    assisted: {
        title: "Sell with an agent's help",
        lead: 'Sell privately, and book a local agent only for the parts you want. Each task has a fixed price, and you pay when it is done.',
        steps: [
            'Choose a package and list your home',
            'Book a task from your dashboard',
            'A local agent accepts and does it',
            'You pay when it is done, and leave a review',
        ],
    },
    agent: {
        title: 'Sell with a local agent',
        lead: 'A local agent runs the whole sale. Compare agents by the homes they sell and their reviews, and ask up to three for a free appraisal.',
        steps: [
            'Find agents who cover your suburb',
            'Ask up to three for a free appraisal, or let us match you',
            'Compare their advice and fees',
            'Choose your agent',
        ],
    },
} as const;

/** One way to sell, in more detail (Sprint 29.7). */
export default function SellWay({ way, packages, tasks, houseUrl }: SellWayProps) {
    const c = copy[way];

    return (
        <PlatformLayout title={c.title}>
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <p className="text-sm">
                    <a href="/sell" className="underline">
                        Three ways to sell
                    </a>
                </p>
                <h1 className="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">{c.title}</h1>
                <p className="text-brand-muted mt-2 max-w-3xl text-lg">
                    <Rich text={c.lead} />
                </p>

                <h2 className="mt-10 text-2xl font-bold">How it works</h2>
                <ol className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    {c.steps.map((s, i) => (
                        <li key={s} className="border-brand-line rounded-xl border bg-white p-4 text-sm">
                            <span className="bg-brand-ink mb-2 inline-flex size-7 items-center justify-center rounded-full text-xs font-bold text-white">
                                {i + 1}
                            </span>
                            <p>{s}</p>
                        </li>
                    ))}
                </ol>

                {way === 'assisted' && tasks.length > 0 && (
                    <>
                        <h2 className="mt-10 text-2xl font-bold">What an agent can do for you</h2>
                        <ul className="mt-4 grid gap-3 sm:grid-cols-2">
                            {tasks.map((t) => (
                                <li key={t.key} className="border-brand-line rounded-xl border bg-white p-4">
                                    <p className="font-semibold">{t.label}</p>
                                    <p className="text-brand-muted text-sm">{t.help}</p>
                                </li>
                            ))}
                        </ul>
                        <p className="text-brand-muted mt-3 text-sm">
                            Local agents set their own fixed price for each task; you see it before you book.
                        </p>
                    </>
                )}

                {way !== 'agent' && packages.length > 0 && (
                    <>
                        <h2 className="mt-10 text-2xl font-bold">{way === 'assisted' ? 'Start with a package' : 'Packages'}</h2>
                        <p className="text-brand-muted mt-1 text-sm">Prices are before GST; GST is added when you pay.</p>
                        <div className="mt-4">
                            <PackageCards packages={packages} startUrl={`${houseUrl}/estimate`} />
                        </div>
                    </>
                )}

                {way === 'agent' && (
                    <div className="mt-10 flex flex-wrap gap-3">
                        <a
                            href="/agents"
                            className="bg-brand-ink inline-flex min-h-11 items-center rounded-full px-6 text-sm font-semibold text-white"
                        >
                            Find an agent
                        </a>
                        <a
                            href="/appraisal"
                            className="border-brand-ink inline-flex min-h-11 items-center rounded-full border px-6 text-sm font-semibold"
                        >
                            Match me with agents
                        </a>
                    </div>
                )}
            </section>
        </PlatformLayout>
    );
}
