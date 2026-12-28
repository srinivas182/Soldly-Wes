import { Link, usePage } from '@inertiajs/react';

import { FinalCta } from '@/components/soldly/marketing/home-sections';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

/** The three steps, in the owner's wording (Sprint 65.2, 28 Dec 2026). */
const steps: [string, string, string[]][] = [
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
        'Go live and say yes to every seller',
        'Launch your brand, set your packages and start listing.',
        [
            'Launch your agency website, agent sites and listing pages together',
            'Create private, agent-assisted and full-service packages at your own prices',
            'Connect Stripe so package payments go straight to your agency',
            'Connect realestate.com.au and Domain, and publish to socialrealestate.ai',
        ],
    ],
];

/** How it works (Sprint 52.2): sign up, move in free, go live. */
export default function HowItWorks() {
    const name = usePage<SharedData>().props.brand?.name ?? 'SoldSolo';

    return (
        <PlatformLayout title="How it works">
            <section className="mx-auto max-w-6xl px-4 pt-12 pb-20 sm:px-6">
                <h1 className="font-display max-w-[18ch] text-5xl leading-[1.02] font-bold tracking-tight sm:text-6xl">
                    From sign-up to live within 3 days.
                </h1>
                <p className="text-brand-muted mt-5 max-w-2xl text-lg">
                    Three simple steps to run your agency your way. Starting fresh or switching systems, we’ll help you get set up.
                </p>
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
                    <Link href="/agencies/join" className="bg-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold text-white">
                        Start free trial
                    </Link>
                    <Link href="/move" className="border-brand-ink inline-flex min-h-12 items-center rounded-full border px-6 font-semibold">
                        More about switching
                    </Link>
                </div>
                <p className="text-brand-muted mt-4">Already have listings online? We’ll help you plan the switch so they stay live.</p>
            </section>
            <FinalCta
                name={name}
                trialDays={14}
                title="Ready to say yes to every seller?"
                text={`Launch your own agency or bring your existing one across. Try ${name} free for 14 days, and we’ll move your data at no cost.`}
                note="No card needed. No setup fee. No lock-in contract."
            />
        </PlatformLayout>
    );
}
