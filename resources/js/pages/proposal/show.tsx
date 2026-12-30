import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

import InputError from '@/components/input-error';
import { type BrandData, BrandFontFaces, brandFontList, brandFontStyle } from '@/components/soldly/brand-fonts';
import { type PublicReview, ReviewList } from '@/components/soldly/review-list';
import { type SharedData } from '@/types';

interface PublicProposal {
    status: string;
    address: string;
    owner: string;
    intro: string | null;
    about: string | null;
    method: string;
    price_low: number | null;
    price_high: number | null;
    comparables: { address: string; price: number; sold: string; notes?: string | null }[];
    marketing: { item: string; cost_cents: number }[];
    marketing_total: number;
    commission_percent: string | null;
    commission: number | null;
    fees_note: string | null;
    demand: { count: number | null } | null;
    reviews: PublicReview[];
    agency: { name: string; logo: string | null; colour: string | null; licence: string; brand?: BrandData };
    agent: { name: string; email: string; phone: string | null; photo: string | null; bio: string | null };
    accepted: boolean;
}

const dollars = (n: number) => `$${n.toLocaleString('en-AU')}`;
const cents = (n: number) => `$${(n / 100).toLocaleString('en-AU', { maximumFractionDigits: 2 })}`;

function device(): string {
    const w = window.innerWidth;

    return w < 640 ? 'phone' : w < 1024 ? 'tablet' : 'computer';
}

/** Records which sections are read and for how long, and that the page was opened. */
function useTracking(token: string) {
    const seen = useRef<Record<string, number>>({});
    useEffect(() => {
        const send = (section: string, seconds = 0) => {
            const body = new Blob([JSON.stringify({ section, seconds, device: device() })], { type: 'application/json' });
            if (!navigator.sendBeacon?.(`/proposals/${token}/views`, body)) {
                void fetch(`/proposals/${token}/views`, {
                    method: 'POST',
                    body,
                    headers: { 'Content-Type': 'application/json' },
                    keepalive: true,
                }).catch(() => undefined);
            }
        };
        send('open');
        const started: Record<string, number> = {};
        const observer = new IntersectionObserver(
            (entries) => {
                for (const e of entries) {
                    const id = (e.target as HTMLElement).dataset.section ?? '';
                    if (e.isIntersecting) {
                        started[id] = Date.now();
                    } else if (started[id]) {
                        seen.current[id] = (seen.current[id] ?? 0) + Math.round((Date.now() - started[id]) / 1000);
                        delete started[id];
                    }
                }
            },
            { threshold: 0.5 },
        );
        document.querySelectorAll('[data-section]').forEach((el) => observer.observe(el));
        const flush = () => {
            for (const id of Object.keys(started)) {
                seen.current[id] = (seen.current[id] ?? 0) + Math.round((Date.now() - started[id]) / 1000);
                started[id] = Date.now();
            }
            for (const [id, s] of Object.entries(seen.current)) {
                if (s > 0) {
                    send(id, s);
                }
            }
            seen.current = {};
        };
        const onHide = () => document.visibilityState === 'hidden' && flush();
        document.addEventListener('visibilitychange', onHide);

        return () => {
            observer.disconnect();
            document.removeEventListener('visibilitychange', onHide);
        };
    }, [token]);
}

function Section({ id, title, children }: { id: string; title: string; children: React.ReactNode }) {
    return (
        <section data-section={id} aria-labelledby={`s-${id}`} className="border-brand-line rounded-2xl border bg-white p-5">
            <h2 id={`s-${id}`} className="text-lg font-semibold">
                {title}
            </h2>
            <div className="mt-2 grid gap-2">{children}</div>
        </section>
    );
}

/** The owner's proposal: price, buyers, marketing, fees and the agent, with accept and ask. */
export default function ProposalShow({ token, proposal }: { token: string; proposal: PublicProposal }) {
    useTracking(token);
    const { flash } = usePage<SharedData>().props;
    const accept = useForm({ name: proposal.owner, agree: false as boolean });
    const ask = useForm({ question: '' });
    const accent = proposal.agency.colour ?? '#1F5C4A';
    const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2';

    return (
        <div className="bg-brand-cream min-h-screen" style={brandFontStyle(proposal.agency.brand)}>
            <Head title={`Proposal: ${proposal.address}`} />
            {proposal.agency.brand && <BrandFontFaces fonts={brandFontList(proposal.agency.brand)} />}
            <header className="mx-auto flex max-w-2xl items-center gap-3 px-4 pt-6 sm:px-6">
                {proposal.agency.logo ? (
                    <img src={proposal.agency.logo} alt={proposal.agency.name} className="h-10 object-contain" />
                ) : (
                    <p className="font-bold">{proposal.agency.name}</p>
                )}
            </header>
            <main className="mx-auto grid max-w-2xl gap-4 px-4 py-6 sm:px-6">
                <div>
                    <p className="text-brand-muted text-sm">Proposal for {proposal.owner}</p>
                    <h1 className="text-2xl font-bold">{proposal.address}</h1>
                </div>
                {proposal.intro && (
                    <Section id="intro" title="Hello">
                        <p className="whitespace-pre-line">{proposal.intro}</p>
                    </Section>
                )}
                <Section id="price" title="What we think it's worth">
                    {proposal.price_low ? (
                        <p className="text-2xl font-bold" style={{ color: accent }}>
                            {dollars(proposal.price_low)}
                            {proposal.price_high && proposal.price_high !== proposal.price_low ? ` to ${dollars(proposal.price_high)}` : ''}
                        </p>
                    ) : (
                        <p>We'll advise on price after we've seen the home.</p>
                    )}
                    {proposal.comparables.length > 0 && (
                        <ul className="grid gap-1 text-sm">
                            {proposal.comparables.map((c) => (
                                <li key={c.address}>
                                    {c.address}: <strong>{dollars(c.price)}</strong>, sold {c.sold}
                                    {c.notes ? ` (${c.notes})` : ''}
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
                {proposal.demand?.count && (
                    <Section id="demand" title="Buyers looking now">
                        <p>
                            <strong>{proposal.demand.count} buyers</strong> on SoldSolo are looking for a home like yours right now.
                        </p>
                    </Section>
                )}
                <Section id="method" title="How we'd sell it">
                    <p>{proposal.method}</p>
                </Section>
                <Section id="marketing" title="Marketing plan">
                    <dl className="grid gap-1 text-sm">
                        {proposal.marketing.map((m) => (
                            <div key={m.item} className="flex justify-between gap-3">
                                <dt>{m.item}</dt>
                                <dd>{cents(m.cost_cents)}</dd>
                            </div>
                        ))}
                        <div className="border-brand-line flex justify-between gap-3 border-t pt-1 font-semibold">
                            <dt>Total</dt>
                            <dd>{cents(proposal.marketing_total)}</dd>
                        </div>
                    </dl>
                </Section>
                <Section id="fees" title="Commission and fees">
                    <p>
                        Commission: <strong>{proposal.commission_percent}%</strong> of the sale price, including GST
                        {proposal.commission ? ` (about ${cents(proposal.commission)} at the top of our range)` : ''}.
                    </p>
                    {proposal.fees_note && <p className="text-sm">{proposal.fees_note}</p>}
                </Section>
                <Section id="agent" title="Your agent">
                    <div className="flex items-center gap-3">
                        {proposal.agent.photo && <img src={proposal.agent.photo} alt="" className="size-16 rounded-full object-cover" />}
                        <div>
                            <p className="font-semibold">{proposal.agent.name}</p>
                            {proposal.agent.phone && (
                                <a href={`tel:${proposal.agent.phone}`} className="block underline">
                                    {proposal.agent.phone}
                                </a>
                            )}
                            <a href={`mailto:${proposal.agent.email}`} className="underline">
                                {proposal.agent.email}
                            </a>
                        </div>
                    </div>
                    {proposal.agent.bio && <p className="text-sm">{proposal.agent.bio}</p>}
                </Section>
                {proposal.reviews.length > 0 && (
                    <Section id="reviews" title="What sellers say">
                        <ReviewList reviews={proposal.reviews} agency={proposal.agency.name} />
                    </Section>
                )}
                {proposal.about && (
                    <Section id="about" title={`About ${proposal.agency.name}`}>
                        <p className="whitespace-pre-line">{proposal.about}</p>
                        <p className="text-brand-muted text-xs">Licence {proposal.agency.licence}</p>
                    </Section>
                )}
                <section className="border-brand-line grid gap-3 rounded-2xl border bg-white p-5" aria-labelledby="next-title">
                    <h2 id="next-title" className="text-lg font-semibold">
                        Next step
                    </h2>
                    {proposal.accepted || flash.status === 'proposal-accepted' ? (
                        <p role="status">Thank you. {proposal.agent.name} will send you the listing authority to sign.</p>
                    ) : (
                        <form
                            className="grid gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                accept.post(`/proposals/${token}/accept`, { preserveScroll: true });
                            }}
                        >
                            <label className="font-medium">
                                Your name
                                <input className={field} value={accept.data.name} onChange={(e) => accept.setData('name', e.target.value)} required />
                            </label>
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={accept.data.agree}
                                    onChange={(e) => accept.setData('agree', e.target.checked)}
                                />
                                I'd like to go ahead. Send me the listing authority to read and sign. (Nothing is binding until I sign it.)
                            </label>
                            <InputError message={accept.errors.agree ?? accept.errors.name} />
                            <div>
                                <button
                                    type="submit"
                                    disabled={accept.processing}
                                    className="rounded-xl px-4 py-2 font-semibold text-white"
                                    style={{ backgroundColor: accent }}
                                >
                                    Go ahead
                                </button>
                            </div>
                        </form>
                    )}
                    {flash.status === 'proposal-question' ? (
                        <p role="status">Thanks, your question went to {proposal.agent.name}.</p>
                    ) : (
                        <form
                            className="grid gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                ask.post(`/proposals/${token}/question`, { preserveScroll: true });
                            }}
                        >
                            <label className="font-medium">
                                Or ask a question
                                <textarea
                                    className={field}
                                    rows={3}
                                    value={ask.data.question}
                                    onChange={(e) => ask.setData('question', e.target.value)}
                                    required
                                />
                            </label>
                            <div>
                                <button type="submit" disabled={ask.processing} className="border-brand-line rounded-xl border px-4 py-2">
                                    Send my question
                                </button>
                            </div>
                        </form>
                    )}
                    <a target="_blank" rel="noopener noreferrer" href={`/proposals/${token}/pdf`} className="text-sm underline">
                        Download this proposal as a PDF
                    </a>
                </section>
                <p className="text-brand-muted text-xs">
                    {proposal.agent.name} can see when this page is opened and which parts are read, to know when to follow up. We don't record your
                    location or IP address.
                </p>
            </main>
        </div>
    );
}
