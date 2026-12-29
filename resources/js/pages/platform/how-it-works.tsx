import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { FinalCta } from '@/components/soldly/marketing/home-sections';
import PlatformLayout from '@/layouts/platform-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

type Audience = 'agencies' | 'agents' | 'sellers';
type Step = [string, string, string[]];

/** The agency steps, in the owner's wording (Sprint 65.2, 28 Dec 2026). */
const AGENCY_STEPS: Step[] = [
    [
        'Set up your agency',
        'Choose your plan, web address, design and team in about 10 minutes.',
        [
            'Select your plan and number of agents, and see your total cost upfront',
            'Choose your web address and check instantly that it’s available',
            'Preview all 10 website designs with your agency’s name',
            'Add your agency details and team, with no card needed for your free trial',
        ],
    ],
    [
        'Bring your data, or start fresh',
        'Switching systems? We’ll move your data for free. New agency? Go straight to step 3.',
        [
            'Move from Mantis, Rex, VaultRE, AgentBox, MRI Eagle or a spreadsheet',
            'Bring across your contacts, listings, photos, notes and history',
            'Review a full report before anything goes live',
            'Keep your old CRM in sync while your team changes over (Rex, VaultRE, AgentBox and MRI Eagle)',
        ],
    ],
    [
        'Go live and win more sellers',
        'Launch your brand and start listing.',
        [
            'Launch your agency website, agent sites and listing pages together',
            'Bring your team in, each with their own login and website',
            'Accept seller leads from home owners near you',
            'Connect realestate.com.au and Domain, and publish to socialrealestate.ai',
        ],
    ],
];

/** Solo agents (Sprint 70.6): the same three steps, for one licensed agent trading in their own name. */
const SOLO_STEPS: Step[] = [
    [
        'Set up in your own name',
        'Choose your plan, web address and design in about 10 minutes.',
        [
            'One simple price for one person, with no team costs',
            'Enter your ABN and licence so buyers and sellers can trust you',
            'Choose your web address and preview the website designs with your name',
            'No card needed for your free trial',
        ],
    ],
    [
        'Bring your data, or start fresh',
        'Leaving an agency or another system? We’ll move your data for free.',
        [
            'Move from Mantis, Rex, VaultRE, AgentBox, MRI Eagle or a spreadsheet',
            'Bring across your contacts, listings, photos and notes',
            'Review a full report before anything goes live',
        ],
    ],
    [
        'Go live and win sellers',
        'Publish straight away. There is no one to wait for.',
        [
            'Your listings go live as soon as you publish them',
            'Your own website, listing pages and contact forms',
            'Accept seller leads from home owners near you',
            'Connect realestate.com.au and Domain, and publish to socialrealestate.ai',
        ],
    ],
];

/** Private sellers (Sprint 70.6): what a home owner does, matching the private seller test story. */
const SELLER_STEPS: Step[] = [
    [
        'Find out what your home is worth',
        'Start with a free price estimate. No account needed.',
        [
            'Enter your address and the number of bedrooms, bathrooms and car spaces',
            'See a price range for your home straight away',
            'Create a free account to keep your estimate and start your listing',
        ],
    ],
    [
        'Write your listing and choose a package',
        'Our Listing Studio walks you through it, one page at a time.',
        [
            'Check the property details and tick the features',
            'Let the AI writer suggest a headline and description, then change anything you like',
            'Add your photos and floor plan',
            'Choose a package and pay. We check every listing before it goes live',
        ],
    ],
    [
        'Meet buyers and sell',
        'Everything buyers send comes to one place.',
        [
            'Add open homes and let buyers book a time',
            'Answer questions in your inbox',
            'See every offer in one place and accept the one you want',
            'Want an expert? Ask a verified local agent for help at any time',
        ],
    ],
];

const TABS: { key: Audience; label: string }[] = [
    { key: 'agencies', label: 'Agencies' },
    { key: 'agents', label: 'Solo agents' },
    { key: 'sellers', label: 'Private sellers' },
];

/** How it works (Sprint 52.2, one tab per customer since Sprint 70.6): sign up, move in free, go live. */
export default function HowItWorks({
    sellersOpen = false,
    houseUrl = '',
    audience = 'agencies',
}: {
    sellersOpen?: boolean;
    houseUrl?: string;
    audience?: Audience;
}) {
    const name = usePage<SharedData>().props.brand?.name ?? 'SoldSolo';
    const [current, setCurrent] = useState<Audience>(audience);
    const tabs = TABS.filter((t) => sellersOpen || t.key !== 'sellers');
    const steps = current === 'agents' ? SOLO_STEPS : current === 'sellers' ? SELLER_STEPS : AGENCY_STEPS;

    const intro = {
        agencies: 'Three simple steps to run your agency your way. Starting fresh or switching systems, we’ll help you get set up.',
        agents: 'Three simple steps to work in your own name, without the costs of an office or a team.',
        sellers: `Three simple steps to sell your own home with ${name}, and keep the commission.`,
    }[current];

    return (
        <PlatformLayout title="How it works">
            <section className="mx-auto max-w-6xl px-4 pt-12 pb-20 sm:px-6">
                <h1 className="font-display max-w-[18ch] text-5xl leading-[1.02] font-bold tracking-tight sm:text-6xl">
                    {current === 'sellers' ? 'From price estimate to sold.' : 'From sign-up to live within 3 days.'}
                </h1>
                <div role="group" aria-label="How it works for" className="mt-8 flex flex-wrap gap-2 text-sm font-semibold">
                    {tabs.map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            aria-pressed={current === t.key}
                            onClick={() => setCurrent(t.key)}
                            className={cn(
                                'inline-flex min-h-11 items-center rounded-full border px-5',
                                current === t.key ? 'border-brand-ink bg-brand-ink text-white' : 'border-brand-line hover:border-brand-ink bg-white',
                            )}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>
                <p className="text-brand-muted mt-5 max-w-2xl text-lg">{intro}</p>
                <ol className="border-brand-ink mt-14 border-t-2">
                    {steps.map(([title, text, details], i) => (
                        <li key={title} className="border-brand-line grid gap-6 border-b py-10 md:grid-cols-[120px_1fr_1.2fr]">
                            <span className="font-display text-brand-green text-7xl leading-none font-extrabold" aria-hidden="true">
                                {i + 1}
                            </span>
                            <div>
                                <h2 className="font-display text-3xl font-bold tracking-tight">
                                    <span className="sr-only">Step {i + 1}: </span>
                                    {title}
                                </h2>
                                <p className="text-brand-muted mt-2 text-lg">{text}</p>
                            </div>
                            <ul className="space-y-2">
                                {details.map((d) => (
                                    <li key={d} className="flex gap-3">
                                        <span
                                            aria-hidden="true"
                                            className="border-brand-green mt-1.5 h-3 w-1.5 shrink-0 rotate-45 border-r-2 border-b-2"
                                        />
                                        {d}
                                    </li>
                                ))}
                            </ul>
                        </li>
                    ))}
                </ol>
                <div className="mt-10 flex flex-wrap gap-3">
                    {current === 'sellers' ? (
                        <>
                            <a
                                href={houseUrl || '/'}
                                className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold text-white"
                            >
                                Get a free price estimate
                            </a>
                            <Link
                                href="/pricing?for=sellers"
                                className="border-brand-ink inline-flex min-h-12 items-center rounded-full border px-6 font-semibold"
                            >
                                See packages and prices
                            </Link>
                        </>
                    ) : (
                        <>
                            <Link
                                href={current === 'agents' ? '/solo-agents/join' : '/agencies/join'}
                                className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold text-white"
                            >
                                {current === 'agents' ? 'Start solo agent trial' : 'Start free trial'}
                            </Link>
                            <Link href="/move" className="border-brand-ink inline-flex min-h-12 items-center rounded-full border px-6 font-semibold">
                                More about switching
                            </Link>
                        </>
                    )}
                </div>
                {current !== 'sellers' && (
                    <p className="text-brand-muted mt-4">Already have listings online? We’ll help you plan the switch so they stay live.</p>
                )}
            </section>
            {current !== 'sellers' && (
                <FinalCta
                    name={name}
                    trialDays={14}
                    title="Ready to win more sellers?"
                    text={
                        current === 'agents'
                            ? `Work in your own name with ${name}. Try it free for 14 days, and we’ll move your data at no cost.`
                            : `Launch your own agency or bring your existing one across. Try ${name} free for 14 days, and we’ll move your data at no cost.`
                    }
                    note="No card needed. No setup fee. No lock-in contract."
                />
            )}
        </PlatformLayout>
    );
}
