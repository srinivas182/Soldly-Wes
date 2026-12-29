import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarCheck, CircleCheck, ExternalLink, Globe, LayoutDashboard } from 'lucide-react';

import { Logo } from '@/components/soldly/logo';
import { type SharedData } from '@/types';

interface JoinThanksProps {
    name: string;
    agency: string;
    /** Sprint 69.2: a solo agent's welcome, with no team step. */
    solo?: boolean;
    url: string | null;
    plan: string | null;
    trialEnds: string | null;
    email: string | null;
}

/**
 * "Welcome to Soldly" (Sprint 53.2, owner test 1d): the page straight after sign-up. What is ready, when the trial
 * ends, and one button into the dashboard: they are already signed in, so it opens straight away.
 */
export default function JoinThanks({ name, agency, url, plan, trialEnds, email, solo = false }: JoinThanksProps) {
    const brand = usePage<SharedData>().props.brand?.name ?? 'SoldSolo';
    const ready = [
        { icon: Globe, title: 'Your website is live', text: url ? url.replace(/^https?:\/\//, '') : 'In the design you chose' },
        { icon: CircleCheck, title: 'Your email is confirmed', text: email ?? 'Your sign-in is ready' },
        {
            icon: CalendarCheck,
            title: `${plan ?? 'Your'} plan, free trial`,
            text: trialEnds ? `Free until ${trialEnds}. No card needed.` : 'No card needed.',
        },
    ];

    return (
        <main className="bg-brand-ink flex min-h-screen flex-col text-white">
            <Head title={`Welcome to ${brand}`} />
            <header className="mx-auto w-full max-w-5xl px-6 py-6">
                <Logo inverted />
            </header>
            <section className="mx-auto flex w-full max-w-5xl flex-1 flex-col justify-center px-6 pb-20">
                <p className="text-brand-gold font-semibold">You’re all set{name ? `, ${name}` : ''}.</p>
                <h1 className="font-display mt-3 max-w-[18ch] text-5xl leading-[1.04] font-bold tracking-tight sm:text-6xl">
                    Welcome to {brand}, {agency}.
                </h1>
                <p className="mt-5 max-w-2xl text-lg text-white/75">
                    {solo
                        ? 'Your account is set up and your free trial has started. Your dashboard walks you through the next steps: your logo, your contacts and your first listing.'
                        : 'Your agency is set up and your free trial has started. Your dashboard walks you through the next three steps: your logo, your team and your first listing.'}
                </p>
                <ul className="mt-10 grid gap-4 md:grid-cols-3">
                    {ready.map((r) => (
                        <li key={r.title} className="rounded-2xl border border-white/15 bg-white/5 p-5">
                            <r.icon className="text-brand-gold size-6" aria-hidden="true" />
                            <p className="mt-3 font-semibold">{r.title}</p>
                            <p className="mt-1 text-sm [overflow-wrap:anywhere] text-white/70">{r.text}</p>
                        </li>
                    ))}
                </ul>
                <div className="mt-10 flex flex-wrap items-center gap-3">
                    <Link
                        href="/agency/welcome"
                        className="text-brand-ink inline-flex min-h-12 items-center gap-2 rounded-full bg-white px-6 font-semibold"
                    >
                        <LayoutDashboard className="size-5" aria-hidden="true" /> Go to my dashboard
                    </Link>
                    {url && (
                        <a
                            href={url}
                            target="_blank"
                            rel="noopener"
                            className="inline-flex min-h-12 items-center gap-2 rounded-full border border-white/50 px-6 font-semibold"
                        >
                            See my website <ExternalLink className="size-4" aria-hidden="true" />
                            <span className="sr-only"> (opens in a new tab)</span>
                        </a>
                    )}
                </div>
            </section>
        </main>
    );
}
