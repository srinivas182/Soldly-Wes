import { Building2, Home, KeyRound, UserRound } from 'lucide-react';

import PlatformLayout from '@/layouts/platform-layout';

/**
 * "Who's signing up?" (Sprint 29.7, reworked in Sprint 70.6). Every "Start free trial" button lands here, so an
 * agency, a solo agent, a home owner and a buyer each reach the right sign-up. While private selling is closed,
 * home owners are sent to verified local agents instead.
 */
export default function Start({ houseUrl, sellersOpen = false }: { houseUrl: string; sellersOpen?: boolean }) {
    const choices = [
        {
            icon: Building2,
            title: 'An agency',
            text: 'Your website, CRM, team and portals in one place. Free trial, no card needed.',
            href: '/agencies/join',
            action: 'Start agency trial',
        },
        {
            icon: UserRound,
            title: 'A solo agent',
            text: 'Licensed and working in your own name? One simple price, with no team costs. Free trial, no card needed.',
            href: '/solo-agents/join',
            action: 'Start solo agent trial',
        },
        sellersOpen
            ? {
                  icon: KeyRound,
                  title: 'Selling my own home',
                  text: 'Sell privately and keep the commission. A free price estimate, then list on the big portals.',
                  href: '/features/private-sellers',
                  action: 'See how selling privately works',
              }
            : {
                  icon: KeyRound,
                  title: 'Selling my own home',
                  text: 'Ask verified local agents for a free appraisal.',
                  href: '/sell',
                  action: 'Find a local agent',
              },
        {
            icon: Home,
            title: 'Buying a home',
            text: 'Free for buyers, always. Save homes, book inspections and make offers.',
            href: `${houseUrl}/register?for=buyer`,
            action: 'Create a free buyer account',
        },
    ];

    return (
        <PlatformLayout title="Start free">
            <section className="mx-auto max-w-4xl px-4 py-10 sm:px-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Who is signing up?</h1>
                <p className="text-brand-muted mt-2 text-lg">Choose the one that fits you best. You can change your mind later.</p>
                <ul className="mt-8 grid gap-4 sm:grid-cols-2">
                    {choices.map((c) => (
                        <li key={c.title}>
                            <a
                                href={c.href}
                                aria-label={`${c.title}: ${c.action}`}
                                className="border-brand-line hover:border-brand-ink focus-visible:outline-brand-ink flex h-full gap-4 rounded-2xl border bg-white p-5 focus-visible:outline-2"
                            >
                                <c.icon className="text-brand-green size-7 shrink-0" aria-hidden="true" />
                                <span>
                                    <span className="block text-lg font-bold">{c.title}</span>
                                    <span className="text-brand-muted block text-sm">{c.text}</span>
                                    <span className="text-brand-green mt-3 block font-semibold underline">{c.action}</span>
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
