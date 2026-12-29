import { Link } from '@inertiajs/react';
import { Copy, ExternalLink, Image, ListPlus, Mail, PartyPopper, UserPlus } from 'lucide-react';
import { useState } from 'react';

import BackOfficeShell from '@/layouts/back-office-shell';

interface WelcomeProps {
    agency: string;
    url: string | null;
    website: boolean;
    plan: string | null;
    trialEnds: string | null;
    agents: number;
    emailConfirmed: boolean;
    email: string | null;
    support: string;
    /** Sprint 69.2: a solo agent has no team to invite, so they import contacts instead. */
    solo?: boolean;
}

/**
 * "You're in": the page after an agency signs up (Sprint 51.6). Their web address, when the trial ends, what
 * was set up, and the three things to do next.
 */
export default function Welcome({ agency, url, website, plan, trialEnds, agents, emailConfirmed, email, support, solo = false }: WelcomeProps) {
    const [copied, setCopied] = useState(false);
    const copy = () => {
        if (!url) return;
        void navigator.clipboard?.writeText(url).then(() => {
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        });
    };
    const steps = [
        {
            icon: Image,
            title: 'Add your logo and colours',
            text: 'Your website, emails and brochures use them.',
            href: '/agency/setup#brand',
            label: 'Add your logo',
        },
        solo
            ? {
                  icon: UserPlus,
                  title: 'Bring your contacts',
                  text: 'Upload a spreadsheet of past buyers and sellers, so your call list starts full.',
                  href: '/agency/contacts',
                  label: 'Add contacts',
              }
            : {
                  icon: UserPlus,
                  title: 'Invite your team',
                  text:
                      agents > 1
                          ? `You priced for ${agents} agents. Each gets a login and their own website.`
                          : 'Each agent gets a login and their own website.',
                  href: '/agency/team',
                  label: 'Invite your team',
              },
        {
            icon: ListPlus,
            title: 'Add your first listing',
            text: 'The listing studio writes the words and checks the photos with you.',
            href: '/agency/listings/new',
            label: 'Add a listing',
        },
    ];

    return (
        <BackOfficeShell area="agency" title="Welcome">
            <div className="mx-auto max-w-3xl space-y-8 py-4">
                <div className="bg-brand-ink rounded-3xl p-8 text-white sm:p-10">
                    <PartyPopper className="size-10" aria-hidden="true" />
                    <h1 className="mt-4 text-4xl font-bold tracking-tight">You’re in, {agency}</h1>
                    <p className="mt-3 text-lg text-white/85">
                        Your free trial of {plan ?? 'SoldSolo'} has started{trialEnds ? ` and runs until ${trialEnds}` : ''}. No card is needed until
                        then.
                    </p>
                    {url && (
                        <div className="mt-6 rounded-2xl bg-white/10 p-4">
                            <p className="text-sm text-white/75">Your web address</p>
                            <p className="mt-1 text-xl font-semibold break-all">{url.replace(/^https?:\/\//, '').replace(/\/$/, '')}</p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <a
                                    href={url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="text-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full bg-white px-4 font-semibold"
                                >
                                    <ExternalLink className="size-4" aria-hidden="true" /> Open your website
                                </a>
                                <button
                                    type="button"
                                    onClick={copy}
                                    className="inline-flex min-h-11 items-center gap-2 rounded-full border border-white/40 px-4 font-semibold"
                                >
                                    <Copy className="size-4" aria-hidden="true" /> {copied ? 'Copied' : 'Copy address'}
                                </button>
                            </div>
                        </div>
                    )}
                </div>

                <section aria-labelledby="ready" className="border-brand-line rounded-3xl border bg-white p-6 sm:p-8">
                    <h2 id="ready" className="text-xl font-semibold">
                        Already set up for you
                    </h2>
                    <ul className="mt-4 space-y-2">
                        {[
                            website ? 'Your website, live with the design you picked' : 'Your website, ready for a design in the website builder',
                            ...(solo
                                ? ['Your own web address and agent profile']
                                : [
                                      'Your team page, which lists each agent as you invite them',
                                      'Private-sale packages sellers can buy from you, paid to you',
                                  ]),
                            'Your back office: contacts, listings, enquiries and offers',
                        ].map((t) => (
                            <li key={t} className="flex gap-2">
                                <span className="bg-brand-green mt-2 size-2 shrink-0 rounded-full" aria-hidden="true" />
                                {t}
                            </li>
                        ))}
                    </ul>
                </section>

                <section aria-labelledby="next">
                    <h2 id="next" className="text-xl font-semibold">
                        Your next three steps
                    </h2>
                    <ol className="mt-4 grid gap-4 sm:grid-cols-3">
                        {steps.map((s, i) => (
                            <li key={s.title} className="border-brand-line flex flex-col rounded-3xl border bg-white p-5">
                                <span className="text-brand-muted text-sm font-semibold">Step {i + 1}</span>
                                <s.icon className="text-brand-green mt-2 size-7" aria-hidden="true" />
                                <h3 className="mt-3 font-semibold">{s.title}</h3>
                                <p className="text-brand-muted mt-1 flex-1 text-sm">{s.text}</p>
                                <Link
                                    href={s.href}
                                    className="bg-brand-ink mt-4 inline-flex min-h-11 items-center justify-center rounded-full px-4 text-sm font-semibold text-white"
                                >
                                    {s.label}
                                </Link>
                            </li>
                        ))}
                    </ol>
                </section>

                {!emailConfirmed && (
                    <p className="bg-tone-amber-bg text-tone-amber-fg flex gap-3 rounded-2xl p-4">
                        <Mail className="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                        <span>
                            Please confirm your email: we sent a link to <strong>{email}</strong>. Your listings can go to the portals once it’s
                            confirmed and we’ve checked your licence.{' '}
                            <Link href="/verify-email" className="font-semibold underline">
                                Confirm with a code instead
                            </Link>
                        </span>
                    </p>
                )}

                <p className="text-brand-muted text-center text-sm">
                    Questions? Email{' '}
                    <a href={`mailto:${support}`} className="underline">
                        {support}
                    </a>{' '}
                    or see the{' '}
                    <Link href="/agency/setup" className="underline">
                        setup checklist
                    </Link>
                    .
                </p>
            </div>
        </BackOfficeShell>
    );
}
