import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { lastError } from '@/lib/last-error';
import { type SharedData } from '@/types';

type Area = 'agency' | 'agent' | 'seller';

export interface IdeaRow {
    id: number;
    kind: 'idea' | 'problem' | 'security';
    title: string;
    body: string;
    status: string;
    status_label: string;
    status_note: string | null;
    votes: number;
    voted: boolean;
    following: boolean;
    mine: boolean;
    by: string | null;
    created_at: string;
    shoutout?: string | null;
    shoutout_post?: string | null;
}

export interface Credits {
    balance: number;
    founding: boolean;
    history: { at: string; amount: number; reason: string; note: string | null; expires_at: string | null }[];
}

export interface IdeasProps {
    area: Area;
    sort: 'top' | 'new';
    q: string;
    board: IdeaRow[];
    building: IdeaRow[];
    mine: IdeaRow[];
    credits?: Credits;
}

const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white disabled:opacity-60';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-4 text-sm font-medium';
const field =
    'border-brand-line focus-visible:ring-brand-green mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none focus-visible:ring-2';
const TONE: Record<string, string> = {
    planned: 'bg-tone-orange-bg text-tone-orange-fg',
    building: 'bg-tone-orange-bg text-tone-orange-fg',
    shipped: 'bg-tone-green-bg text-tone-green-fg',
    fixed: 'bg-tone-green-bg text-tone-green-fg',
    confirmed: 'bg-tone-orange-bg text-tone-orange-fg',
    declined: 'bg-tone-gray-bg text-tone-gray-fg',
};

function Status({ row }: { row: IdeaRow }) {
    return (
        <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${TONE[row.status] ?? 'bg-tone-gray-bg text-tone-gray-fg'}`}>
            {row.status_label}
        </span>
    );
}

function IdeaItem({ row, area }: { row: IdeaRow; area: Area }) {
    const post = (what: 'vote' | 'follow', on: boolean) => router.post(`/${area}/ideas/${row.id}/${what}`, { on }, { preserveScroll: true });
    const open = row.kind === 'idea' && !['shipped', 'declined'].includes(row.status);

    return (
        <li className="border-brand-line flex gap-3 border-t py-3 first:border-t-0">
            {row.kind === 'idea' && (
                <button
                    type="button"
                    disabled={!open}
                    aria-pressed={row.voted}
                    aria-label={`${row.voted ? 'Remove your vote for' : 'Vote for'} "${row.title}", ${row.votes} ${row.votes === 1 ? 'vote' : 'votes'}`}
                    onClick={() => post('vote', !row.voted)}
                    className={`flex min-h-14 w-14 shrink-0 flex-col items-center justify-center rounded-xl border text-sm font-semibold ${row.voted ? 'border-brand-ink bg-brand-cream' : 'border-brand-line bg-white'}`}
                >
                    <span aria-hidden="true">▲</span>
                    {row.votes}
                </button>
            )}
            <div className="min-w-0 flex-1 text-sm">
                <p className="flex flex-wrap items-center gap-2 font-semibold">
                    {row.title} <Status row={row} />
                </p>
                <p className="text-brand-muted mt-1 whitespace-pre-line">{row.body}</p>
                {row.status_note && <p className="mt-1">Our answer: {row.status_note}</p>}
                {row.shoutout === 'asked' && row.shoutout_post && (
                    <div className="bg-brand-cream mt-2 rounded-xl p-3">
                        <p className="font-medium">Can we thank you publicly on our social media?</p>
                        <p className="mt-1 italic">“{row.shoutout_post}”</p>
                        <div className="mt-2 flex gap-2">
                            <button
                                type="button"
                                className={button}
                                onClick={() => router.post(`/${area}/ideas/${row.id}/shoutout`, { yes: true }, { preserveScroll: true })}
                            >
                                Yes, post it
                            </button>
                            <button
                                type="button"
                                className={ghost}
                                onClick={() => router.post(`/${area}/ideas/${row.id}/shoutout`, { yes: false }, { preserveScroll: true })}
                            >
                                No thanks
                            </button>
                        </div>
                    </div>
                )}
                <p className="text-brand-muted mt-1 flex flex-wrap items-center gap-3 text-xs">
                    {row.mine ? 'You sent this' : row.by ? `From ${row.by}` : null}
                    <button type="button" className="underline" onClick={() => post('follow', !row.following)}>
                        {row.following ? 'Stop following' : 'Follow'}
                    </button>
                </p>
            </div>
        </li>
    );
}

/** Share an idea, report a problem, or tell us privately about a security problem. */
function ShareForm({ area }: { area: Area }) {
    const { url } = usePage<SharedData>();
    const form = useForm<{
        kind: 'idea' | 'problem' | 'security';
        title: string;
        body: string;
        share_name: boolean;
        page: string;
        browser: string;
        screen: string;
        error: string;
        screenshot: File | null;
    }>({
        kind: 'idea',
        title: '',
        body: '',
        share_name: false,
        page: '',
        browser: '',
        screen: '',
        error: '',
        screenshot: null,
    });
    const [similar, setSimilar] = useState<{ id: number; title: string; votes: number; status: string }[]>([]);

    useEffect(() => {
        if (form.data.kind !== 'idea' || form.data.title.trim().length < 5) {
            setSimilar([]);
            return;
        }
        const timer = window.setTimeout(() => {
            fetch(`/${area}/ideas/similar?q=${encodeURIComponent(form.data.title)}`, { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : []))
                .then((rows) => setSimilar(Array.isArray(rows) ? rows : []))
                .catch(() => setSimilar([]));
        }, 400);
        return () => window.clearTimeout(timer);
    }, [area, form.data.kind, form.data.title]);

    const submit = () => {
        form.transform((data) => ({
            ...data,
            // Problems carry where they happened, never personal data.
            page: data.kind === 'idea' ? '' : document.referrer ? new URL(document.referrer).pathname : url.split('?')[0],
            browser: data.kind === 'idea' ? '' : navigator.userAgent,
            screen: data.kind === 'idea' ? '' : `${window.innerWidth}x${window.innerHeight}`,
            error: data.kind === 'idea' ? '' : (lastError() ?? ''),
        }));
        form.post(`/${area}/ideas`, { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form
            className="space-y-3 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="What is it?">
                {(
                    [
                        ['idea', 'An idea'],
                        ['problem', 'Something isn’t working'],
                        ['security', 'A security problem'],
                    ] as const
                ).map(([k, label]) => (
                    <button
                        key={k}
                        type="button"
                        role="radio"
                        aria-checked={form.data.kind === k}
                        onClick={() => form.setData('kind', k)}
                        className={`min-h-10 rounded-full border px-4 font-medium ${form.data.kind === k ? 'border-brand-ink bg-brand-cream' : 'border-brand-line bg-white'}`}
                    >
                        {label}
                    </button>
                ))}
            </div>
            {form.data.kind === 'security' && (
                <p className="text-brand-muted">Only our team sees this. Please don’t share it anywhere else until we’ve fixed it.</p>
            )}
            <label className="block">
                <span className="font-medium">{form.data.kind === 'idea' ? 'Your idea in a line' : 'What went wrong, in a line'}</span>
                <input className={field} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} maxLength={160} />
                <InputError message={form.errors.title} />
            </label>
            {similar.length > 0 && (
                <div className="bg-brand-cream rounded-xl p-3">
                    <p className="font-medium">Already on the board? Vote for it instead:</p>
                    <ul className="mt-1 space-y-1">
                        {similar.map((s) => (
                            <li key={s.id} className="flex flex-wrap items-center gap-2">
                                {s.title}{' '}
                                <span className="text-brand-muted">
                                    · {s.votes} votes · {s.status}
                                </span>
                                <button
                                    type="button"
                                    className="underline"
                                    onClick={() =>
                                        router.post(
                                            `/${area}/ideas/${s.id}/vote`,
                                            { on: true },
                                            { preserveScroll: true, onSuccess: () => form.reset() },
                                        )
                                    }
                                >
                                    Vote for this
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            <label className="block">
                <span className="font-medium">
                    {form.data.kind === 'idea' ? 'How would it help you?' : 'What were you doing, and what happened?'}
                </span>
                <textarea className={field} rows={4} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} maxLength={5000} />
                <InputError message={form.errors.body} />
            </label>
            {form.data.kind !== 'idea' && (
                <label className="block">
                    <span className="font-medium">A screenshot (optional)</span>
                    <input
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        className="mt-1 block"
                        onChange={(e) => form.setData('screenshot', e.target.files?.[0] ?? null)}
                    />
                    <span className="text-brand-muted block">
                        We’ll also send the page you were on, your browser and the last error on the page. Never your contacts or listings.
                    </span>
                    <InputError message={form.errors.screenshot} />
                </label>
            )}
            {form.data.kind === 'idea' && (
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.data.share_name} onChange={(e) => form.setData('share_name', e.target.checked)} />
                    Show my first name with it
                </label>
            )}
            <button type="submit" className={button} disabled={form.processing}>
                {form.data.kind === 'idea' ? 'Share my idea' : 'Send it to the team'}
            </button>
        </form>
    );
}

const REASONS: Record<string, string> = {
    idea_shipped: 'Your idea shipped',
    problem_confirmed: 'A problem you reported',
    security_confirmed: 'A security problem you reported',
    hq_grant: 'From the SoldSolo team',
    ai_use: 'AI use beyond your allowance',
    expired: 'Expired',
};

/** AI credits earned for helping build SoldSolo (Sprint 35.2). */
function CreditsCard({ credits }: { credits: Credits }) {
    return (
        <SectionCard title="Your AI credits" className="mb-5">
            <p className="text-2xl font-semibold">{credits.balance.toLocaleString('en-AU')}</p>
            <p className="text-brand-muted text-sm">
                Earned when your ideas ship or problems you report are confirmed. They pay for AI use beyond your monthly allowance and last 12
                months.
            </p>
            {credits.founding && (
                <p className="bg-tone-green-bg text-tone-green-fg mt-2 inline-block rounded-full px-3 py-1 text-xs font-semibold">
                    Founding contributor
                </p>
            )}
            {credits.history.length > 0 && (
                <details className="mt-3 text-sm">
                    <summary className="cursor-pointer font-medium">History</summary>
                    <ul className="mt-2 space-y-1">
                        {credits.history.map((h, i) => (
                            <li key={i}>
                                <span className={h.amount > 0 ? 'text-tone-green-fg font-semibold' : 'text-brand-muted font-semibold'}>
                                    {h.amount > 0 ? `+${h.amount}` : h.amount}
                                </span>{' '}
                                {REASONS[h.reason] ?? h.reason}
                                {h.note && <span className="text-brand-muted">: {h.note}</span>}
                                <span className="text-brand-muted">
                                    {' '}
                                    · {new Date(h.at).toLocaleDateString('en-AU')}
                                    {h.expires_at && `, use by ${new Date(h.expires_at).toLocaleDateString('en-AU')}`}
                                </span>
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </SectionCard>
    );
}

export default function Ideas({ area, sort, q, board, building, mine, credits }: IdeasProps) {
    const { flash } = usePage<SharedData & { flash: { status?: string | null } }>().props;
    const [tab, setTab] = useState<'board' | 'building' | 'mine'>('board');
    const [search, setSearch] = useState(q);
    const list = tab === 'board' ? board : tab === 'building' ? building : mine;

    return (
        <BackOfficeShell area={area} title="Ideas and problems">
            <PageHeader
                title="Help us build SoldSolo"
                description="Everyone gets everything we build. Tell us what would make your work easier, or what isn’t working, and we’ll tell you when it moves."
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <div className="grid gap-5 lg:grid-cols-[1fr_2fr]">
                <div>
                    {credits && <CreditsCard credits={credits} />}
                    <SectionCard title="Share an idea or report a problem">
                        <ShareForm area={area} />
                    </SectionCard>
                </div>
                <SectionCard title="Ideas">
                    <div className="flex flex-wrap items-center gap-2" role="tablist" aria-label="Which ideas">
                        {(
                            [
                                ['board', 'All ideas'],
                                ['building', 'What we’re building'],
                                ['mine', 'Yours'],
                            ] as const
                        ).map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                role="tab"
                                aria-selected={tab === key}
                                onClick={() => setTab(key)}
                                className={`min-h-10 rounded-full border px-4 text-sm font-medium ${tab === key ? 'border-brand-ink bg-brand-cream' : 'border-brand-line bg-white'}`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                    {tab === 'board' && (
                        <form
                            className="mt-3 flex flex-wrap gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.get(`/${area}/ideas`, { q: search, sort }, { preserveScroll: true });
                            }}
                        >
                            <label className="sr-only" htmlFor="idea-search">
                                Search ideas
                            </label>
                            <input
                                id="idea-search"
                                className={`${field} mt-0 max-w-xs`}
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search ideas"
                            />
                            <button type="submit" className={ghost}>
                                Search
                            </button>
                            <button
                                type="button"
                                className={ghost}
                                onClick={() =>
                                    router.get(`/${area}/ideas`, { q: search, sort: sort === 'top' ? 'new' : 'top' }, { preserveScroll: true })
                                }
                            >
                                {sort === 'top' ? 'Newest first' : 'Most votes first'}
                            </button>
                        </form>
                    )}
                    {list.length === 0 ? (
                        <p className="text-brand-muted mt-4 text-sm">
                            {tab === 'mine'
                                ? 'You haven’t sent anything yet.'
                                : tab === 'building'
                                  ? 'Nothing planned yet. Your votes decide what comes next.'
                                  : 'No ideas yet. Be the first.'}
                        </p>
                    ) : (
                        <ul className="mt-3" role="tabpanel">
                            {list.map((row) => (
                                <IdeaItem key={row.id} row={row} area={area} />
                            ))}
                        </ul>
                    )}
                </SectionCard>
            </div>
        </BackOfficeShell>
    );
}
