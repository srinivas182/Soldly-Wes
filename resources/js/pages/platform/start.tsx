import { Building2, Home, KeyRound, UserRound } from 'lucide-react';

import PlatformLayout from '@/layouts/platform-layout';

/** "I want to…" (Sprint 29.7): each person goes to the right sign-up. */
export default function Start({ houseUrl }: { houseUrl: string }) {
    const choices = [
        { icon: KeyRound, title: 'Sell my home', text: 'Get a free price estimate, then choose how to sell.', href: '/sell' },
        { icon: Home, title: 'Buy or rent a home', text: 'Search every home, save them and get alerts.', href: `${houseUrl}/register` },
        { icon: UserRound, title: 'Join as an agent', text: 'Your profile, website and leads on Soldly.', href: '/websites' },
        { icon: Building2, title: 'Join as an agency', text: 'Your branded site, CRM and listing distribution. Free trial.', href: '/agencies/join' },
    ];

    return (
        <PlatformLayout title="Join">
            <section className="mx-auto max-w-4xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">I want to…</h1>
                <ul className="mt-8 grid gap-4 sm:grid-cols-2">
                    {choices.map((c) => (
                        <li key={c.title}>
                            <a href={c.href} className="border-brand-line hover:border-brand-ink flex h-full gap-4 rounded-2xl border bg-white p-5">
                                <c.icon className="text-brand-green size-7 shrink-0" aria-hidden="true" />
                                <span>
                                    <span className="block text-lg font-bold">{c.title}</span>
                                    <span className="text-brand-muted block text-sm">{c.text}</span>
                                </span>
                            </a>
                        </li>
                    ))}
                </ul>
                <p className="text-brand-muted mt-6 text-sm">
                    Already have an account?{' '}
                    <a href="/login" className="underline">
                        Sign in
                    </a>
                </p>
            </section>
        </PlatformLayout>
    );
}
