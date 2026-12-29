import { Link, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';

import { AudienceTabs } from '@/components/soldly/marketing/audiences';
import PlatformLayout from '@/layouts/platform-layout';
import { formatCents, formatPrice } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Journey } from '@/pages/platform/features';
import { type SharedData } from '@/types';

interface Module {
    key: string;
    name: string;
    challenge: string;
    answer: string;
    points: string[];
    image: string;
}

interface Content {
    title: string;
    text: string;
    journeyLabel: string;
    journey: [string, string][];
    modules: Module[];
    cta: { title: string; text: string; primary: { href: string; label: string }; secondary: { href: string; label: string } };
}

function solo(name: string, fromCents: number): Content {
    return {
        title: 'Your name on the door, without the overheads.',
        text: `For licensed agents who trade in their own name. Your website, contacts, listings and marketing in one place on ${name}, with no office or team costs.`,
        journeyLabel: 'A solo agent’s journey',
        journey: [
            ['Join', 'Pick a plan and confirm your licence.'],
            ['Launch your website', 'Choose a design. Live within 3 days.'],
            ['Bring your contacts', 'Upload a spreadsheet or connect your CRM.'],
            ['Win the listing', 'Book appraisals and send the agreement online.'],
            ['Create your listing', 'Write it with AI and check every photo.'],
            ['Publish', 'To your own realestate.com.au and Domain accounts.'],
            ['Sell it', 'Inspections, buyers and offers in one place.'],
            ['Grow', 'Hiring? Move to an agency plan and keep it all.'],
        ],
        modules: [
            {
                key: 'website',
                name: 'Your website',
                challenge: 'Looking established when you work on your own.',
                answer: 'A website in your name that wins appraisals while you’re out.',
                points: [
                    'Your own web address, or your own domain',
                    'Ready-made designs you can change yourself',
                    'Appraisal and call booking built in',
                ],
                image: '/images/marketing/agent-site.jpg',
            },
            {
                key: 'contacts',
                name: 'Contacts and follow-up',
                challenge: 'Leads go cold when you’re busy selling.',
                answer: 'Every contact, call and next step in one list, every morning.',
                points: ['Seller pipeline and a daily call list', 'Follow-up plans and newsletters', 'AI summaries of every lead'],
                image: '/images/marketing/app-todo.jpg',
            },
            {
                key: 'listings',
                name: 'Listings and portals',
                challenge: 'Hours of admin before a listing goes live.',
                answer: 'Write, check and publish a listing in one sitting.',
                points: [
                    'AI listing studio and online agency agreements',
                    'Publish to your own realestate.com.au and Domain accounts',
                    'A price guide and floor plans on every listing',
                ],
                image: '/images/marketing/listing-prestige.jpg',
            },
            {
                key: 'buyers',
                name: 'Buyers and offers',
                challenge: 'Keeping track of every buyer on your own.',
                answer: 'Enquiries, inspections and offers in one place, with vendor reports that write themselves.',
                points: ['Inspection booking and buyer scores', 'Online offers', 'Vendor reports'],
                image: '/images/marketing/app-pipeline.jpg',
            },
        ],
        cta: {
            title: 'Start in your own name this week.',
            text: `Plans from ${formatCents(fromCents)} a month, before GST. No setup fee, no lock-in contract.`,
            primary: { href: '/pricing?for=agents', label: 'See solo agent plans' },
            secondary: { href: '/go-independent', label: 'See what you would keep' },
        },
    };
}

function sellers(name: string, fromCents: number | null): Content {
    return {
        title: 'Sell your home yourself. Never sell it alone.',
        text: `One fixed price instead of commission. Your listing on the major portals, with enquiries, inspections and offers in one place. Want an expert? A verified local agent on ${name} can help.`,
        journeyLabel: 'Selling your home privately',
        journey: [
            ['Know your price', 'A free price estimate for your home.'],
            ['Choose a package', 'Do it yourself, or with a local agent’s help.'],
            ['Create your listing', 'Write it with AI help and add your photos.'],
            ['Go live', 'On the major portals.'],
            ['Meet buyers', 'Book inspections and answer enquiries.'],
            ['Take offers', 'Compare every offer in one place.'],
            ['Sold', 'Hand over to your conveyancer.'],
        ],
        modules: [
            {
                key: 'yourself',
                name: 'Do it yourself',
                challenge: 'Agent commission on a $900,000 home can be $18,000 or more.',
                answer: 'One fixed price, paid up front, and you stay in charge of the sale.',
                points: ['Packages for every budget', 'AI listing studio', 'Enquiries answered day and night'],
                image: '/images/marketing/listing-prestige.jpg',
            },
            {
                key: 'help',
                name: 'With a local agent’s help',
                challenge: 'Not sure about pricing, open homes or negotiating?',
                answer: `Tell us what you need. Verified local agents on ${name} are told, and one will contact you.`,
                points: ['Only verified local agents', 'You see who you’re working with in your account', 'Help with one task, or the whole sale'],
                image: '/images/agents/woman-blazer.jpg',
            },
            {
                key: 'buyers',
                name: 'Buyers and offers',
                challenge: 'Juggling calls, open homes and offers on your own.',
                answer: 'Every enquiry, inspection and offer lands in one place.',
                points: ['Inspection booking', 'An online offers room', 'Reminders for every next step'],
                image: '/images/site-templates/coastal-room.jpg',
            },
        ],
        cta: {
            title: 'Ready to sell?',
            text: fromCents ? `Packages from ${formatPrice(fromCents)}. No commission.` : 'No commission. One fixed price.',
            primary: { href: '/pricing?for=sellers', label: 'See packages and prices' },
            secondary: { href: '/sell/agent-assisted', label: 'Get help from a local agent' },
        },
    };
}

/** Why us for solo agents and for private sellers (Sprint 69.3); agencies keep their own page at /features. */
export default function WhyAudience({
    audience,
    soloFromCents,
    sellerFromCents,
    sellersOpen = false,
}: {
    audience: 'agents' | 'sellers';
    soloFromCents: number;
    sellerFromCents: number | null;
    sellersOpen?: boolean;
}) {
    const name = usePage<SharedData>().props.brand?.name ?? 'SoldSolo';
    const c = audience === 'agents' ? solo(name, soloFromCents) : sellers(name, sellerFromCents);

    return (
        <PlatformLayout tone="dark" title={audience === 'agents' ? `${name} for solo agents` : `Sell your home with ${name}`}>
            <section className="bg-brand-ink pb-16 text-white">
                <div className="mx-auto max-w-6xl px-4 pt-10 sm:px-6 lg:pt-16">
                    <div className="mb-10">
                        <AudienceTabs current={audience} page="why" tone="dark" sellersOpen={sellersOpen} />
                    </div>
                    <h1 className="font-display max-w-[16ch] text-5xl leading-[1.02] font-bold tracking-tight sm:text-6xl">{c.title}</h1>
                    <p className="mt-5 max-w-2xl text-lg text-white/75">{c.text}</p>
                    <div className="mt-8 flex flex-wrap gap-3">
                        <Link
                            href={c.cta.primary.href}
                            className="bg-brand-gold text-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold"
                        >
                            {c.cta.primary.label}
                        </Link>
                    </div>
                    <Journey steps={c.journey} label={c.journeyLabel} />
                </div>
            </section>

            {c.modules.map((m, i) => (
                <section
                    key={m.key}
                    id={m.key}
                    aria-labelledby={`${m.key}-title`}
                    className={cn('border-brand-line border-b py-20', i % 2 === 0 && 'bg-white')}
                >
                    <div className="mx-auto grid max-w-6xl items-center gap-12 px-4 sm:px-6 lg:grid-cols-2 lg:gap-16">
                        <div className={cn(i % 2 === 1 && 'lg:order-2')}>
                            <p className="text-brand-green font-semibold">{m.name}</p>
                            <h2 id={`${m.key}-title`} className="font-display mt-3 max-w-[20ch] text-4xl leading-[1.05] font-bold tracking-tight">
                                {m.answer}
                            </h2>
                            <p className="text-brand-muted mt-4 text-lg">
                                <span className="text-brand-ink font-semibold">The challenge: </span>
                                {m.challenge}
                            </p>
                            <ul className="mt-6 space-y-2">
                                {m.points.map((p) => (
                                    <li key={p} className="flex gap-2">
                                        <Check className="text-brand-green mt-1 size-4 shrink-0" aria-hidden="true" />
                                        <span>{p}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <img
                            src={m.image}
                            alt=""
                            className="border-brand-line aspect-[4/3] w-full rounded-3xl border object-cover shadow-[0_24px_60px_-30px_rgba(16,36,31,.45)]"
                        />
                    </div>
                </section>
            ))}

            <section className="bg-brand-ink py-20 text-white">
                <div className="mx-auto max-w-6xl px-4 sm:px-6">
                    <h2 className="font-display max-w-[18ch] text-4xl font-bold tracking-tight sm:text-5xl">{c.cta.title}</h2>
                    <p className="mt-4 text-lg text-white/75">{c.cta.text}</p>
                    <div className="mt-8 flex flex-wrap gap-3">
                        <Link
                            href={c.cta.primary.href}
                            className="bg-brand-gold text-brand-ink inline-flex min-h-12 items-center rounded-full px-6 font-semibold"
                        >
                            {c.cta.primary.label}
                        </Link>
                        <Link
                            href={c.cta.secondary.href}
                            className="inline-flex min-h-12 items-center rounded-full border border-white/40 px-6 font-semibold"
                        >
                            {c.cta.secondary.label}
                        </Link>
                    </div>
                </div>
            </section>
        </PlatformLayout>
    );
}
