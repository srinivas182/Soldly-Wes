import { Handshake, KeyRound, UserRound } from 'lucide-react';

import { Rich } from '@/components/soldly/listed-on';
import PlatformLayout from '@/layouts/platform-layout';

interface SellProps {
    privateFrom: number | null;
    houseUrl: string;
}

/** The three ways to sell, side by side (Sprint 29.7). */
export default function Sell({ privateFrom }: SellProps) {
    const ways = [
        {
            icon: KeyRound,
            title: 'Sell it yourself',
            href: '/sell/privately',
            you: 'Show buyers through, answer questions, accept the offer you like.',
            us: 'Your listing on realestate.com.au, Domain and more, open-home bookings, online offers and the paperwork checklist.',
            cost: privateFrom !== null ? `A fixed package, from $${privateFrom.toLocaleString('en-AU')}` : 'A fixed package',
            suits: 'Owners who are happy to show their home and want to keep the commission.',
        },
        {
            icon: Handshake,
            title: "With an agent's help",
            href: '/sell/agent-assisted',
            you: 'Run the sale yourself, and hand over only the parts you want.',
            us: 'A local agent books in for a price review, open homes, negotiating or paperwork, at a fixed price for each.',
            cost: 'Your package, plus a fixed price for each task you book',
            suits: 'Owners who want a hand with the hard parts, without paying full commission.',
        },
        {
            icon: UserRound,
            title: 'With an agent',
            href: '/sell/with-an-agent',
            you: 'Choose your agent and agree the fee.',
            us: 'Compare local agents and ask up to three for a free appraisal, or let us match you.',
            cost: "The agent's commission and marketing, agreed with them",
            suits: 'Owners who want someone else to run the whole sale.',
        },
    ];
    const rows: { label: string; key: 'you' | 'us' | 'cost' | 'suits' }[] = [
        { label: 'What you do', key: 'you' },
        { label: 'What you get', key: 'us' },
        { label: 'What it costs', key: 'cost' },
        { label: 'Suits', key: 'suits' },
    ];

    return (
        <PlatformLayout title="Three ways to sell your home">
            <section className="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Three ways to sell your home</h1>
                <p className="text-brand-muted mt-2 max-w-2xl">
                    Side by side, so you can pick the one that suits you. You can change your mind later.
                </p>

                <div className="mt-8 grid gap-6 md:grid-cols-3">
                    {ways.map((w) => (
                        <article key={w.title} className="border-brand-line flex flex-col rounded-2xl border bg-white p-6">
                            <w.icon className="text-brand-green size-8" aria-hidden="true" />
                            <h2 className="mt-4 text-xl font-bold">{w.title}</h2>
                            <dl className="mt-3 flex-1 space-y-3 text-sm">
                                {rows.map((r) => (
                                    <div key={r.key}>
                                        <dt className="font-semibold">{r.label}</dt>
                                        <dd className="text-brand-muted">
                                            <Rich text={w[r.key]} />
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                            <a
                                href={w.href}
                                className="bg-brand-ink mt-6 inline-flex min-h-11 items-center justify-center rounded-full px-5 text-sm font-semibold text-white"
                            >
                                More about {w.title.charAt(0).toLowerCase() + w.title.slice(1)}
                            </a>
                        </article>
                    ))}
                </div>
            </section>
        </PlatformLayout>
    );
}
