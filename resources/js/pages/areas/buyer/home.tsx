import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, Bell, CalendarPlus, CheckCircle2, Circle, FileText, Heart, Home, Search, Sparkles, Tag } from 'lucide-react';

import { BookingLink } from '@/components/soldly/booking-dialog';
import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import { StatusBadge } from '@/components/soldly/status-badge';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

type Tone = 'orange' | 'blue' | 'green' | 'gray';

interface MatchCard {
    id: string;
    address: string;
    price: string;
    beds: number | null;
    baths: number | null;
    cars: number | null;
    photo: string | null;
    strength: string;
    score: number;
    reasons: string[];
    link: string;
    new: boolean;
}

interface BuyerHomeProps {
    next: { text: string; url: string; tone: Tone }[];
    matches: MatchCard[];
    homes_for_you: { kind: string; suburb: string | null; reasons: string[]; url: string; new: boolean }[];
    saved: { address: string | null; price: string | null; status: string | null; change: string | null; url: string | null }[];
    saved_count: number;
    inspections: { address: string | null; when: string | null; calendar: string; url: string }[];
    offers: { address: string | null; status: string; your_turn: boolean; url: string }[];
    paperwork: { to_sign: number; documents: number };
    settlement: {
        address: string | null;
        status: string;
        done: number;
        total: number;
        next: { label: string; due: string | null } | null;
        url: string | null;
    }[];
    readiness: { key: string; label: string; done: boolean; why: string; url: string }[];
    searches: number;
}

const rooms = (m: { beds: number | null; baths: number | null; cars: number | null }) =>
    [m.beds !== null && `${m.beds} bed`, m.baths !== null && `${m.baths} bath`, m.cars !== null && `${m.cars} car`].filter(Boolean).join(' · ');

const toneClass: Record<Tone, string> = {
    orange: 'bg-tone-orange-bg text-tone-orange-fg',
    blue: 'bg-tone-blue-bg text-tone-blue-fg',
    green: 'bg-tone-green-bg text-tone-green-fg',
    gray: 'bg-white border border-brand-line',
};

/** The buyer's dashboard (mockup 05): the next step first, then everything about their search, on one phone screen. */
export default function BuyerHome(props: BuyerHomeProps) {
    const { auth } = usePage<SharedData>().props;
    const firstName = auth.user.name.split(' ')[0];
    const { next, matches, homes_for_you, saved, saved_count, inspections, offers, paperwork, settlement, readiness, searches } = props;
    const ready = readiness.filter((r) => r.done).length;

    return (
        <BackOfficeShell area="buyer" title="My home search">
            <PageHeader
                title={`Hi ${firstName}`}
                description={
                    searches > 0
                        ? `${searches} saved ${searches === 1 ? 'search' : 'searches'} working for you.`
                        : 'Save a search and we will find homes for you.'
                }
                actions={
                    <Link
                        href="/buyer/search"
                        className="bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-5 font-semibold text-white"
                    >
                        <Search className="size-4" aria-hidden /> Search homes
                    </Link>
                }
            />

            {next.length > 0 && (
                <section aria-label="Your next step" className="mb-5 grid gap-2">
                    <h2 className="sr-only">Your next step</h2>
                    {next.map((step, i) => (
                        <BookingLink
                            key={i}
                            url={step.url}
                            title={step.text}
                            className={`flex min-h-12 items-center justify-between gap-3 rounded-2xl px-4 py-3 font-medium ${toneClass[step.tone]}`}
                        >
                            <span>
                                {i === 0 && <span className="block text-xs font-semibold tracking-wide uppercase">Your next step</span>}
                                {step.text}
                            </span>
                            <ArrowRight className="size-5 shrink-0" aria-hidden />
                        </BookingLink>
                    ))}
                </section>
            )}

            {settlement.length > 0 && (
                <SectionCard title="Steps to settlement" className="mb-5">
                    <ul className="grid gap-3">
                        {settlement.map((s, i) => (
                            <li key={i} className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p className="font-semibold">{s.address}</p>
                                    <p className="text-brand-muted text-sm">
                                        {s.status} · {s.done} of {s.total} steps done
                                        {s.next ? ` · next: ${s.next.label}${s.next.due ? ` by ${s.next.due}` : ''}` : ''}
                                    </p>
                                    <div className="bg-brand-cream mt-2 h-2 w-48 overflow-hidden rounded-full" aria-hidden>
                                        <div className="bg-brand-green h-full" style={{ width: `${s.total ? (s.done / s.total) * 100 : 0}%` }} />
                                    </div>
                                </div>
                                {s.url && (
                                    <a href={s.url} className="text-brand-green min-h-11 content-center text-sm font-medium underline">
                                        See every step<span className="sr-only"> for {s.address}</span>
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                </SectionCard>
            )}

            <div className="grid gap-5 xl:grid-cols-[1.6fr_1fr]">
                <div className="grid content-start gap-5">
                    {homes_for_you.length > 0 && (
                        <SectionCard title="Homes sent to you">
                            <ul className="grid gap-2">
                                {homes_for_you.map((h, i) => (
                                    <li key={i}>
                                        <a
                                            href={h.url}
                                            className="border-brand-line flex min-h-12 items-center justify-between gap-3 rounded-xl border px-4 py-3"
                                        >
                                            <span>
                                                <span className="font-semibold">
                                                    {h.kind === 'preview' ? `Coming soon in ${h.suburb}` : `A home in ${h.suburb}`}
                                                </span>
                                                {h.reasons.length > 0 && (
                                                    <span className="text-brand-muted block text-sm">{h.reasons.join(' · ')}</span>
                                                )}
                                            </span>
                                            {h.new && <StatusBadge tone="green">New</StatusBadge>}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </SectionCard>
                    )}

                    <SectionCard title="New matches" action={{ label: 'Your alerts', href: '/buyer/alerts' }}>
                        {matches.length === 0 ? (
                            <EmptyState
                                icon={Sparkles}
                                title={searches > 0 ? 'No matches yet' : 'Save a search to see matches'}
                                action={
                                    <Link href="/buyer/alerts" className="text-brand-green font-semibold underline">
                                        {searches > 0 ? 'Check your searches' : 'Save a search'}
                                    </Link>
                                }
                            >
                                {searches > 0
                                    ? 'We will tell you the moment a matching home is listed.'
                                    : 'Tell us where and what, and we will find homes for you.'}
                            </EmptyState>
                        ) : (
                            <ul className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
                                {matches.map((m) => (
                                    <li key={m.id} className="border-brand-line overflow-hidden rounded-xl border">
                                        {m.photo ? (
                                            <img src={m.photo} alt="" className="h-36 w-full object-cover" loading="lazy" />
                                        ) : (
                                            <div
                                                className="flex h-36 items-center justify-center bg-gradient-to-br from-[#b9d3c6] to-[#8fb5a3]"
                                                aria-hidden
                                            >
                                                <Home className="size-10 text-white/70" />
                                            </div>
                                        )}
                                        <div className="grid gap-1 p-4">
                                            <div className="flex items-center gap-2">
                                                <StatusBadge tone={m.score >= 70 ? 'green' : 'blue'}>{m.strength}</StatusBadge>
                                                {m.new && <StatusBadge tone="orange">New</StatusBadge>}
                                            </div>
                                            <a href={m.link} className="font-semibold underline-offset-2 hover:underline">
                                                {m.address}
                                            </a>
                                            <p className="text-sm">
                                                <span className="font-bold">{m.price}</span>
                                                {rooms(m) ? ` · ${rooms(m)}` : ''}
                                            </p>
                                            {m.reasons.length > 0 && <p className="text-brand-muted text-sm">Why: {m.reasons.join(', ')}</p>}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard title="Saved homes" action={saved_count > 0 ? { label: `All ${saved_count}`, href: '/buyer/saved' } : undefined}>
                        {saved.length === 0 ? (
                            <EmptyState icon={Heart} title="No saved homes yet">
                                Tap the heart on a listing and we will tell you when its price changes or it sells.
                            </EmptyState>
                        ) : (
                            <ul className="divide-brand-line divide-y">
                                {saved.map((s, i) => (
                                    <li key={i} className="py-3">
                                        {s.url ? (
                                            <a href={s.url} className="font-semibold underline-offset-2 hover:underline">
                                                {s.address}
                                            </a>
                                        ) : (
                                            <p className="font-semibold">{s.address}</p>
                                        )}
                                        <p className="text-brand-muted text-sm">
                                            {s.price} · {s.status}
                                        </p>
                                        {s.change && <p className="text-sm">{s.change}</p>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>

                <div className="grid content-start gap-5">
                    <SectionCard title="Coming up" action={{ label: 'All inspections', href: '/buyer/inspections' }}>
                        {inspections.length === 0 ? (
                            <p className="text-brand-muted text-sm">No inspections booked.</p>
                        ) : (
                            <ul className="grid gap-3">
                                {inspections.map((b, i) => (
                                    <li key={i} className="text-sm">
                                        <BookingLink url={b.url} title={`${b.address}, ${b.when}`} className="font-semibold">
                                            {b.when}
                                        </BookingLink>
                                        <p>{b.address}</p>
                                        <a
                                            href={b.calendar}
                                            className="text-brand-green inline-flex min-h-11 items-center gap-1 font-medium underline"
                                        >
                                            <CalendarPlus className="size-4" aria-hidden /> Add to calendar
                                            <span className="sr-only"> for {b.address}</span>
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>

                    <SectionCard title="Your offers" action={{ label: 'All offers', href: '/buyer/offers' }}>
                        {offers.length === 0 ? (
                            <p className="text-brand-muted flex items-center gap-2 text-sm">
                                <Tag className="size-4" aria-hidden /> No offers yet.
                            </p>
                        ) : (
                            <ul className="grid gap-2 text-sm">
                                {offers.map((o, i) => (
                                    <li key={i} className="flex items-center justify-between gap-2">
                                        <a href={o.url} className="font-medium underline-offset-2 hover:underline">
                                            {o.address}
                                        </a>
                                        <StatusBadge tone={o.your_turn ? 'orange' : 'gray'}>{o.your_turn ? 'Your turn' : o.status}</StatusBadge>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {(paperwork.to_sign > 0 || paperwork.documents > 0) && (
                            <p className="mt-3 flex items-center gap-2 text-sm">
                                <FileText className="size-4" aria-hidden />
                                <Link href="/buyer/offers" className="underline">
                                    {paperwork.to_sign > 0 ? `${paperwork.to_sign} to sign` : ''}
                                    {paperwork.to_sign > 0 && paperwork.documents > 0 ? ', ' : ''}
                                    {paperwork.documents > 0
                                        ? `${paperwork.documents} ${paperwork.documents === 1 ? 'document' : 'documents'} from sellers`
                                        : ''}
                                </Link>
                            </p>
                        )}
                    </SectionCard>

                    <SectionCard title={`Your buying checklist: ${ready} of ${readiness.length}`} action={{ label: 'Update', href: '/buyer/ready' }}>
                        <ul className="grid gap-2 text-sm">
                            {readiness.map((r) => (
                                <li key={r.key} className="flex gap-2">
                                    {r.done ? (
                                        <CheckCircle2 className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden />
                                    ) : (
                                        <Circle className="text-brand-muted mt-0.5 size-4 shrink-0" aria-hidden />
                                    )}
                                    <span>
                                        <a href={r.url} className="font-medium">
                                            {r.label}
                                        </a>
                                        <span className="sr-only">{r.done ? ': done' : ': not done yet'}</span>
                                        <span className="text-brand-muted block">{r.why}</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>

                    {searches === 0 && (
                        <Link href="/buyer/alerts" className="bg-brand-mint flex min-h-12 items-center gap-2 rounded-2xl px-4 py-3 font-semibold">
                            <Bell className="size-5" aria-hidden /> Get alerts for new homes
                        </Link>
                    )}
                </div>
            </div>
        </BackOfficeShell>
    );
}
