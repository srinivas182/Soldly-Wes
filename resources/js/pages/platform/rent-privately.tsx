import { PackageCards, type SellerPackageData } from '@/components/soldly/price-cards';
import PlatformLayout from '@/layouts/platform-layout';

interface RentPrivatelyProps {
    packages: SellerPackageData[];
}

const steps = [
    'Choose a package for your property',
    'Add photos and details with the AI Listing Studio',
    'Go live on realestate.com.au, Domain and SoldSolo',
    'Renters book inspections and apply online',
    'Compare applications and choose your tenant',
];

const tools = [
    ['Applications in one place', 'Renters apply online with their details and documents, so you can compare them side by side.'],
    ['You choose the tenant', 'Shortlist, ask questions and accept the right application. Everyone else is told politely.'],
    ['Inspections booked for you', 'Renters pick a time that suits you, and get reminders before they come.'],
    ['Clearly a private landlord', 'Your listing is labelled "Private landlord", so renters know they are dealing with the owner.'],
] as const;

const questions = [
    ['How long does my listing stay up?', 'Until your property is leased. There are no monthly fees.'],
    ['Can I list for free?', 'Yes. You can list on SoldSolo for free. A package adds realestate.com.au and Domain.'],
    ['Can I get a refund?', 'Yes, until your listing goes live. A package you have not used expires after 12 months.'],
    [
        'Do I still need a lease and bond lodgement?',
        'Yes. The lease, bond and condition report follow the rules in your state. We show you the steps; you sign with your tenant.',
    ],
] as const;

/** Rent out privately (Sprint 30.8): landlord packages, and the tools that come with them. */
export default function RentPrivately({ packages }: RentPrivatelyProps) {
    return (
        <PlatformLayout title="Rent out your property privately">
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Rent out your property privately</h1>
                <p className="text-brand-muted mt-2 max-w-3xl text-lg">
                    List your rental on the big portals for one fixed price, until it is leased. Applications, inspections and choosing your tenant
                    are all in one place.
                </p>

                <h2 className="mt-10 text-2xl font-bold">How it works</h2>
                <ol className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    {steps.map((s, i) => (
                        <li key={s} className="border-brand-line rounded-xl border bg-white p-4 text-sm">
                            <span className="bg-brand-ink mb-2 inline-flex size-7 items-center justify-center rounded-full text-xs font-bold text-white">
                                {i + 1}
                            </span>
                            <p>{s}</p>
                        </li>
                    ))}
                </ol>

                <h2 className="mt-10 text-2xl font-bold">Packages</h2>
                <p className="text-brand-muted mt-1 text-sm">Prices are before GST; GST is added when you pay. Pay once, listed until leased.</p>
                <div className="mt-4">
                    {packages.length > 0 ? (
                        <PackageCards
                            packages={packages}
                            startUrl="/seller/rentals/new"
                            buyUrl={(p) => `/packages/buy?package=${encodeURIComponent(p.slug)}`}
                        />
                    ) : (
                        <p className="text-brand-muted">Landlord packages are coming soon.</p>
                    )}
                </div>
                <p className="mt-4 text-sm">
                    Prefer to start free?{' '}
                    <a href="/seller/rentals/new" className="font-semibold underline">
                        List on SoldSolo for free
                    </a>{' '}
                    and add a package later.
                </p>

                <h2 className="mt-12 text-2xl font-bold">More than a listing</h2>
                <ul className="mt-4 grid gap-3 sm:grid-cols-2">
                    {tools.map(([title, text]) => (
                        <li key={title} className="border-brand-line rounded-xl border bg-white p-4">
                            <p className="font-semibold">{title}</p>
                            <p className="text-brand-muted text-sm">{text}</p>
                        </li>
                    ))}
                </ul>

                <h2 className="mt-12 text-2xl font-bold">Questions</h2>
                <dl className="mt-4 space-y-4">
                    {questions.map(([q, a]) => (
                        <div key={q} className="border-brand-line rounded-xl border bg-white p-4">
                            <dt className="font-semibold">{q}</dt>
                            <dd className="text-brand-muted mt-1 text-sm">{a}</dd>
                        </div>
                    ))}
                </dl>
            </section>
        </PlatformLayout>
    );
}
