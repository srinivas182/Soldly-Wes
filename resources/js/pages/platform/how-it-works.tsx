import { Link, usePage } from '@inertiajs/react';

import { FinalCta, STEPS } from '@/components/soldly/marketing/home-sections';
import PlatformLayout from '@/layouts/platform-layout';
import { type SharedData } from '@/types';

/** What happens in each step, in more detail than the home page (Sprint 52.2). */
const details: string[][] = [
    [
        'Choose your plan and how many agents, and see the total add up.',
        'Pick your web address, with a live check that it is free.',
        'Preview every website design full page with your agency’s name, and choose one.',
        'Add your agency and your team. No card needed for the trial.',
    ],
    [
        'Tell us your current system: Mantis, Rex, VaultRE, AgentBox, MRI Eagle or a spreadsheet.',
        'We bring across contacts, listings, photos, notes and history.',
        'Every record is checked, and you see the report before anything goes live.',
        'Two-way sync can keep your old CRM in step while your team switches.',
    ],
    [
        'Your website, every agent’s site and your listing pages are live from sign-up.',
        'Set your private-sale packages and connect Stripe, so owners pay your agency.',
        'Connect realestate.com.au and Domain, and publish to socialrealestate.ai automatically.',
        'Your listings stay live on the portals the whole time, so buyers never see a gap.',
    ],
];

/** How it works (Sprint 52.2): sign up, move in free, go live. */
export default function HowItWorks() {
    const name = usePage<SharedData>().props.brand?.name ?? 'SoldSolo';

    return (
        <PlatformLayout title="How it works">
            <section className="mx-auto max-w-6xl px-4 pt-12 pb-20 sm:px-6">
                <h1 className="font-display max-w-[18ch] text-5xl leading-[1.02] font-bold tracking-tight sm:text-6xl">
                    From sign-up to live in a day.
                </h1>
                <p className="text-brand-muted mt-5 max-w-2xl text-lg">
                    Three steps to run your agency, and its private-sale business, on {name}. We do the heavy lifting of moving your data.
                </p>
                <ol className="border-brand-ink mt-14 border-t-2">
                    {STEPS.map(([title, text], i) => (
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
                                {details[i].map((d) => (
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
            </section>
            <FinalCta name={name} trialDays={14} />
        </PlatformLayout>
    );
}
