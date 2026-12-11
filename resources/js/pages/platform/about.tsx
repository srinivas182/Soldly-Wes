import { Link } from '@inertiajs/react';
import { Accessibility, BadgeCheck, MapPin, ShieldCheck } from 'lucide-react';

import { PageHero } from '@/components/soldly/page-hero';
import PlatformLayout from '@/layouts/platform-layout';

const values = [
    { icon: MapPin, title: 'Built and hosted in Australia', text: 'Data, files and backups stay in Sydney.' },
    { icon: ShieldCheck, title: 'Agencies own their data', text: 'Your sellers and listings are yours, and you choose who receives them.' },
    { icon: BadgeCheck, title: 'Nothing made up', text: 'No invented reviews or numbers. Results come only from real, settled sales.' },
    { icon: Accessibility, title: 'Accessible to everyone', text: 'Every page is built to the WCAG 2.2 AA standard and works well on a phone.' },
];

/** About SoldSolo (Sprint 19.6 design). */
export default function About() {
    return (
        <PlatformLayout
            title="About SoldSolo"
            description="SoldSolo is Australian private-sale software that lets agencies run their own branded private-sale service and helps owners sell with confidence."
        >
            <PageHero
                eyebrow="About us"
                title="Private sale, made professional"
                intro="SoldSolo is Australian software for private property sales. It gives agencies their own branded private-sale service, and gives owners the tools agents use."
            />

            <section className="bg-white">
                <div className="mx-auto grid max-w-6xl gap-12 px-4 py-16 sm:px-6 lg:grid-cols-2">
                    <div>
                        <h2 className="text-3xl font-bold tracking-tight">Why we built it</h2>
                        <p className="text-brand-muted mt-5 text-lg leading-relaxed">
                            More owners want to sell without paying full commission, but most still want an expert nearby. Existing private-sale tools
                            either leave owners on their own or ask them to pay before they see any value.
                        </p>
                        <p className="text-brand-muted mt-4 text-lg leading-relaxed">
                            SoldSolo shows owners what their home is worth and who is looking before they pay, and lets agencies earn from every
                            owner, not only the ones who sign a full agency agreement.
                        </p>
                    </div>
                    <ul className="grid gap-4 sm:grid-cols-2">
                        {values.map(({ icon: Icon, title, text }) => (
                            <li key={title} className="border-brand-line rounded-2xl border p-6">
                                <span className="bg-brand-green/10 text-brand-green inline-flex size-11 items-center justify-center rounded-xl">
                                    <Icon className="size-5" aria-hidden="true" />
                                </span>
                                <h3 className="mt-4 font-semibold">{title}</h3>
                                <p className="text-brand-muted mt-1.5 text-sm leading-relaxed">{text}</p>
                            </li>
                        ))}
                    </ul>
                </div>
            </section>

            <section className="px-4 py-16 sm:px-6">
                <div className="bg-brand-ink mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-6 rounded-3xl px-8 py-10 text-white">
                    <div>
                        <h2 className="text-2xl font-bold">See SoldSolo for your agency</h2>
                        <p className="mt-2 text-white/80">A 20-minute walk-through of your storefront, seller journey and portal publishing.</p>
                    </div>
                    <div className="flex flex-wrap gap-3">
                        <Link href="/demo" className="text-brand-ink inline-flex min-h-12 items-center rounded-full bg-white px-6 font-semibold">
                            Book a demo
                        </Link>
                        <Link href="/contact" className="inline-flex min-h-12 items-center rounded-full border border-white/40 px-6 font-semibold">
                            Contact us
                        </Link>
                    </div>
                </div>
            </section>
        </PlatformLayout>
    );
}
