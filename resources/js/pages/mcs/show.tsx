import { useState } from 'react';

import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { postJson } from '@/lib/post-json';

export interface McsPageProps {
    area: 'agency' | 'agent';
    about: string;
    case_studies: string[];
    promise: string;
    website: string;
    logo: string | null;
    can_book: boolean;
    referral_url: string;
    referrals: { clicks: number; booked: number };
    opted_out: boolean;
}

interface Check {
    status: 'done' | 'blocked' | 'failed';
    message: string | null;
    result: {
        summary: string;
        what_it_needs: string[];
        stages: { name: string; weeks: number }[];
        weeks: { low: number; high: number };
        cost: { low: number; high: number };
        questions: string[];
    } | null;
}

const button = 'inline-flex min-h-10 items-center rounded-full bg-[#0C447C] px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const money = (n: number) => n.toLocaleString('en-AU', { style: 'currency', currency: 'AUD', maximumFractionDigits: 0 });

/** "Build your idea with MCS" (Sprint 35.3): who MCS is, Idea check, booking and Recommend MCS. */
export default function McsPage({ area, about, case_studies, promise, website, logo, can_book, referral_url, referrals, opted_out }: McsPageProps) {
    const [share, setShare] = useState(false);
    const [idea, setIdea] = useState('');
    const [check, setCheck] = useState<Check | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [copied, setCopied] = useState(false);
    const [hidden, setHidden] = useState(opted_out);

    const book = async () => {
        const res = await postJson<{ url: string | null }>(`/${area}/mcs/events`, { event: 'book_clicked', share }).catch(() => ({ url: null }));
        if (res.url) window.open(res.url, '_blank', 'noopener');
    };
    const runCheck = async () => {
        setBusy(true);
        setError(null);
        try {
            setCheck(await postJson<Check>(`/${area}/mcs/idea-check`, { idea }));
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Something went wrong. Try again.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <BackOfficeShell area={area} title="Build your idea with MCS">
            <PageHeader title="Build your idea with MCS" description={promise} />
            <div className="grid gap-5 lg:grid-cols-2">
                <SectionCard title="Who we are">
                    {logo && <img src={logo} alt="Mayura Consultancy Services" className="mb-3 h-10 w-auto" />}
                    <p className="text-sm">{about}</p>
                    {case_studies.length > 0 && (
                        <ul className="mt-3 list-disc space-y-1 pl-5 text-sm">
                            {case_studies.map((c) => (
                                <li key={c}>{c}</li>
                            ))}
                        </ul>
                    )}
                    <a className="mt-3 inline-block text-sm underline" href={website} target="_blank" rel="noopener noreferrer">
                        {website.replace(/^https:\/\//, '')}
                    </a>
                    {can_book && (
                        <div className="mt-4 space-y-2">
                            <label className="flex items-start gap-2 text-sm">
                                <input type="checkbox" checked={share} onChange={(e) => setShare(e.target.checked)} />
                                Share my name and email with MCS to fill in the booking
                            </label>
                            <button type="button" className={button} onClick={() => void book()}>
                                Book a free call
                            </button>
                        </div>
                    )}
                </SectionCard>

                <SectionCard title="Idea check">
                    <p className="text-brand-muted text-sm">
                        Describe a business idea outside real estate in a few lines. You’ll get a one-page snapshot of what it would take. It’s a
                        guide, not a quote.
                    </p>
                    <label className="mt-2 block text-sm">
                        <span className="sr-only">Your idea</span>
                        <textarea
                            className="border-brand-line block w-full rounded-lg border bg-white px-3 py-2"
                            rows={4}
                            maxLength={1500}
                            value={idea}
                            onChange={(e) => setIdea(e.target.value)}
                            placeholder="An app for my partner's physio clinic so patients can book, pay and get their exercise plans."
                        />
                    </label>
                    {error && (
                        <p role="alert" className="text-tone-red-fg mt-1 text-sm">
                            {error}
                        </p>
                    )}
                    <button type="button" className={`${button} mt-2`} disabled={busy || idea.trim().length < 20} onClick={() => void runCheck()}>
                        {busy ? 'Checking…' : 'Check my idea'}
                    </button>
                    {check && (
                        <div className="mt-4 text-sm" aria-live="polite">
                            {check.result ? (
                                <div className="space-y-2">
                                    <p>{check.result.summary}</p>
                                    {check.result.what_it_needs.length > 0 && (
                                        <ul className="list-disc pl-5">
                                            {check.result.what_it_needs.map((w) => (
                                                <li key={w}>{w}</li>
                                            ))}
                                        </ul>
                                    )}
                                    <p className="font-medium">Stages</p>
                                    <ol className="list-decimal pl-5">
                                        {check.result.stages.map((s) => (
                                            <li key={s.name}>
                                                {s.name}: about {s.weeks} {s.weeks === 1 ? 'week' : 'weeks'}
                                            </li>
                                        ))}
                                    </ol>
                                    <p className="bg-brand-cream rounded-xl p-3">
                                        A guide: {check.result.weeks.low} to {check.result.weeks.high} weeks, around {money(check.result.cost.low)} to{' '}
                                        {money(check.result.cost.high)}. MCS gives you a fixed quote before you commit.
                                    </p>
                                    {check.result.questions.length > 0 && (
                                        <>
                                            <p className="font-medium">Questions to talk through</p>
                                            <ul className="list-disc pl-5">
                                                {check.result.questions.map((q) => (
                                                    <li key={q}>{q}</li>
                                                ))}
                                            </ul>
                                        </>
                                    )}
                                    {can_book && (
                                        <button type="button" className={button} onClick={() => void book()}>
                                            Book a free call with MCS
                                        </button>
                                    )}
                                </div>
                            ) : (
                                <p>{check.message}</p>
                            )}
                        </div>
                    )}
                </SectionCard>

                <SectionCard title="Recommend MCS">
                    <p className="text-sm">
                        Know a business that needs an app, a platform or automation? Share your link. You’ll see when someone books.
                    </p>
                    <div className="mt-2 flex flex-wrap items-center gap-2">
                        <code className="bg-brand-cream rounded-lg px-2 py-1 text-xs break-all">{referral_url}</code>
                        <button
                            type="button"
                            className={ghost}
                            onClick={() => {
                                void navigator.clipboard?.writeText(referral_url);
                                setCopied(true);
                            }}
                        >
                            {copied ? 'Copied' : 'Copy link'}
                        </button>
                    </div>
                    <p className="text-brand-muted mt-2 text-sm">
                        {referrals.clicks} {referrals.clicks === 1 ? 'person has' : 'people have'} opened your link; {referrals.booked} booked a call.
                    </p>
                </SectionCard>

                {hidden && (
                    <SectionCard title="MCS cards are off">
                        <p className="text-sm">You chose not to see MCS cards. This page is always here.</p>
                        <button
                            type="button"
                            className={`${ghost} mt-2`}
                            onClick={() => {
                                void postJson(`/${area}/mcs/events`, { event: 'show_again' }).then(() => setHidden(false));
                            }}
                        >
                            Show MCS cards again
                        </button>
                    </SectionCard>
                )}
            </div>
        </BackOfficeShell>
    );
}
