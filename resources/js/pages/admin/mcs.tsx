import { router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { PageHeader } from '@/components/soldly/page-header';
import { SectionCard } from '@/components/soldly/section-card';
import BackOfficeShell from '@/layouts/back-office-shell';
import { type SharedData } from '@/types';

export interface AdminMcsProps {
    settings: {
        enabled: boolean;
        website: string;
        booking_url: string;
        promise: string;
        about: string;
        case_studies: string;
        cadence_days: number;
        quiet_days: number;
        weekly_rate_low: number;
        weekly_rate_high: number;
        banned_extra: string;
        logo: string | null;
        logo_dark: string | null;
        webhook_url: string;
    };
    cards: {
        id: number;
        angle: string;
        headline: string;
        body: string;
        cta: string;
        active: boolean;
        ab_group?: string | null;
        ab_retired_at?: string | null;
    }[];
    last30: Record<string, number>;
    banned: string[];
    angles?: { id: number; key: string; name: string; description: string; mode: 'review' | 'auto' | 'paused' }[];
    queue?: {
        id: number;
        name: string;
        profile: string | null;
        angle: string | null;
        milestone: string | null;
        headline: string | null;
        body: string | null;
        status: string;
        blocked_reason: string | null;
    }[];
    recent?: { created_at: string; name: string; angle: string | null; headline: string | null; body: string | null }[];
}

const MODES = { review: 'HQ reviews every card', auto: 'Automatic', paused: 'Paused' } as const;

/** One card waiting for HQ: approve as written, edit then approve, or block (Sprint 35.4). */
function QueueItem({ item }: { item: NonNullable<AdminMcsProps['queue']>[number] }) {
    const form = useForm({ decision: 'approve', headline: item.headline ?? '', body: item.body ?? '' });

    return (
        <li className="border-brand-line rounded-xl border p-3 text-sm">
            <p className="font-semibold">
                {item.name} · {item.angle ?? 'no theme'}
                {item.milestone && <span className="text-brand-muted font-normal"> · milestone: {item.milestone.replace('_', ' ')}</span>}
                {item.status === 'blocked' && <span className="text-tone-red-fg font-normal"> · blocked: {item.blocked_reason}</span>}
            </p>
            {item.profile && <p className="text-brand-muted mt-1">{item.profile}</p>}
            <label className="mt-2 block">
                <span className="sr-only">Headline</span>
                <input className={field} value={form.data.headline} onChange={(e) => form.setData('headline', e.target.value)} />
            </label>
            <label className="mt-2 block">
                <span className="sr-only">Text</span>
                <textarea className={field} rows={2} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
            </label>
            <InputError message={form.errors.body} />
            <div className="mt-2 flex gap-2">
                <button
                    type="button"
                    className={button}
                    onClick={() => {
                        form.transform((d) => ({ ...d, decision: 'approve' }));
                        form.post(`/admin/mcs/profiles/${item.id}/review`, { preserveScroll: true });
                    }}
                >
                    Approve
                </button>
                <button
                    type="button"
                    className={ghost}
                    onClick={() => router.post(`/admin/mcs/profiles/${item.id}/review`, { decision: 'block' }, { preserveScroll: true })}
                >
                    Block
                </button>
            </div>
        </li>
    );
}

const field = 'border-brand-line mt-1 block w-full rounded-lg border bg-white px-3 py-2 text-sm';
const button = 'bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold text-white';
const ghost = 'border-brand-line inline-flex min-h-10 items-center rounded-full border bg-white px-3 text-sm font-medium';
const EVENTS: [string, string][] = [
    ['shown', 'Shown'],
    ['opened', 'MCS page opened'],
    ['book_clicked', 'Clicked “Book”'],
    ['booked', 'Booked'],
    ['later', 'Not now'],
    ['never', 'Don’t show again'],
    ['idea_check', 'Idea checks'],
    ['referral_click', 'Referral links opened'],
    ['referral_booked', 'Referrals booked'],
];

/** HQ: the MCS partner card (Sprint 35.3). */
export default function AdminMcs({ settings, cards, last30, banned, angles = [], queue = [], recent = [] }: AdminMcsProps) {
    const { flash } = usePage<SharedData & { flash: { status?: string | null } }>().props;
    const form = useForm<Omit<AdminMcsProps['settings'], 'logo' | 'logo_dark' | 'webhook_url'> & { logo: File | null; logo_dark: File | null }>({
        enabled: settings.enabled,
        website: settings.website,
        booking_url: settings.booking_url,
        promise: settings.promise,
        about: settings.about,
        case_studies: settings.case_studies,
        cadence_days: settings.cadence_days,
        quiet_days: settings.quiet_days,
        weekly_rate_low: settings.weekly_rate_low,
        weekly_rate_high: settings.weekly_rate_high,
        banned_extra: settings.banned_extra,
        logo: null,
        logo_dark: null,
    });
    const card = useForm({ headline: '', body: '', cta: 'Book a free call', angle: 'general', active: true, ab_against: '' });
    const theme = useForm({ name: '', description: '' });

    return (
        <BackOfficeShell area="admin" title="MCS partner">
            <PageHeader
                title="MCS partner"
                description="The card, the MCS page and Idea check in every agency and agent back office. Never anything SoldSolo sells."
                actions={
                    <a href="/admin/mcs/results" className={ghost}>
                        Results
                    </a>
                }
            />
            {typeof flash.status === 'string' && (
                <p role="status" className="bg-tone-green-bg text-tone-green-fg mb-4 rounded-xl p-3 text-sm">
                    {flash.status}
                </p>
            )}
            <SectionCard title="Last 30 days" className="mb-5">
                <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3 lg:grid-cols-5">
                    {EVENTS.map(([k, label]) => (
                        <div key={k} className="bg-brand-cream rounded-xl p-3">
                            <dt className="text-brand-muted">{label}</dt>
                            <dd className="text-lg font-semibold">{last30[k] ?? 0}</dd>
                        </div>
                    ))}
                </dl>
            </SectionCard>
            <div className="grid gap-5 lg:grid-cols-2">
                <SectionCard title="Settings">
                    <form
                        className="space-y-3 text-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post('/admin/mcs/settings', { forceFormData: true, preserveScroll: true });
                        }}
                    >
                        <label className="flex items-center gap-2 font-medium">
                            <input type="checkbox" checked={form.data.enabled} onChange={(e) => form.setData('enabled', e.target.checked)} />
                            Show the MCS card
                        </label>
                        {(
                            [
                                ['website', 'Website'],
                                ['booking_url', 'Booking link (Calendly, GoHighLevel or another https link)'],
                                ['promise', 'The promise under every card'],
                            ] as const
                        ).map(([k, label]) => (
                            <label key={k} className="block">
                                <span className="font-medium">{label}</span>
                                <input className={field} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
                                <InputError message={form.errors[k]} />
                            </label>
                        ))}
                        <label className="block">
                            <span className="font-medium">About MCS (on the MCS page)</span>
                            <textarea className={field} rows={3} value={form.data.about} onChange={(e) => form.setData('about', e.target.value)} />
                            <InputError message={form.errors.about} />
                        </label>
                        <label className="block">
                            <span className="font-medium">Case studies (one per line)</span>
                            <textarea
                                className={field}
                                rows={3}
                                value={form.data.case_studies}
                                onChange={(e) => form.setData('case_studies', e.target.value)}
                            />
                        </label>
                        <div className="grid grid-cols-2 gap-3">
                            {(
                                [
                                    ['cadence_days', 'Show at most every (days)'],
                                    ['quiet_days', 'Not in the first (days)'],
                                    ['weekly_rate_low', 'Idea check: weekly rate from (AUD)'],
                                    ['weekly_rate_high', 'Idea check: weekly rate to (AUD)'],
                                ] as const
                            ).map(([k, label]) => (
                                <label key={k} className="block">
                                    <span className="font-medium">{label}</span>
                                    <input
                                        type="number"
                                        className={field}
                                        value={form.data[k]}
                                        onChange={(e) => form.setData(k, Number(e.target.value))}
                                    />
                                    <InputError message={form.errors[k]} />
                                </label>
                            ))}
                        </div>
                        <label className="block">
                            <span className="font-medium">More words MCS must never use (comma-separated)</span>
                            <input className={field} value={form.data.banned_extra} onChange={(e) => form.setData('banned_extra', e.target.value)} />
                            <span className="text-brand-muted block text-xs">Always blocked: {banned.join(', ')}.</span>
                        </label>
                        <div className="grid grid-cols-2 gap-3">
                            <label className="block">
                                <span className="font-medium">Logo</span>
                                {settings.logo && <img src={settings.logo} alt="Current logo" className="my-1 h-8" />}
                                <input type="file" accept="image/*" onChange={(e) => form.setData('logo', e.target.files?.[0] ?? null)} />
                            </label>
                            <label className="block">
                                <span className="font-medium">Logo for dark backgrounds</span>
                                <input type="file" accept="image/*" onChange={(e) => form.setData('logo_dark', e.target.files?.[0] ?? null)} />
                            </label>
                        </div>
                        <p className="text-brand-muted text-xs">Booking webhook (Calendly or GoHighLevel, optional): {settings.webhook_url}</p>
                        <button type="submit" className={button} disabled={form.processing}>
                            Save settings
                        </button>
                    </form>
                </SectionCard>
                <SectionCard title="Cards">
                    <ul className="space-y-3 text-sm">
                        {cards.map((c) => (
                            <li key={c.id} className="border-brand-line rounded-xl border p-3">
                                <p className="font-semibold">
                                    {c.headline}{' '}
                                    {!c.active && (
                                        <span className="text-brand-muted font-normal">({c.ab_retired_at ? 'lost its A/B test' : 'off'})</span>
                                    )}
                                    {c.ab_group && c.active && <span className="text-brand-muted font-normal"> · A/B test</span>}
                                </p>
                                <p className="text-brand-muted">{c.body}</p>
                                <div className="mt-2 flex gap-2">
                                    <button
                                        type="button"
                                        className={ghost}
                                        onClick={() => router.put(`/admin/mcs/cards/${c.id}`, { ...c, active: !c.active }, { preserveScroll: true })}
                                    >
                                        {c.active ? 'Turn off' : 'Turn on'}
                                    </button>
                                    <button
                                        type="button"
                                        className={ghost}
                                        onClick={() => router.delete(`/admin/mcs/cards/${c.id}`, { preserveScroll: true })}
                                    >
                                        Delete
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                    <form
                        className="mt-4 space-y-3 text-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            card.post('/admin/mcs/cards', { preserveScroll: true, onSuccess: () => card.reset() });
                        }}
                    >
                        <p className="font-semibold">New card</p>
                        <label className="block">
                            <span className="font-medium">Headline</span>
                            <input
                                className={field}
                                value={card.data.headline}
                                onChange={(e) => card.setData('headline', e.target.value)}
                                placeholder="Got a business idea outside real estate?"
                            />
                            <InputError message={card.errors.headline} />
                        </label>
                        <label className="block">
                            <span className="font-medium">Text</span>
                            <textarea className={field} rows={2} value={card.data.body} onChange={(e) => card.setData('body', e.target.value)} />
                            <InputError message={card.errors.body} />
                        </label>
                        <label className="block">
                            <span className="font-medium">Button</span>
                            <input className={field} value={card.data.cta} onChange={(e) => card.setData('cta', e.target.value)} />
                        </label>
                        <label className="block">
                            <span className="font-medium">Test against another card (optional)</span>
                            <select className={field} value={card.data.ab_against} onChange={(e) => card.setData('ab_against', e.target.value)}>
                                <option value="">No, a new card</option>
                                {cards
                                    .filter((c) => c.active)
                                    .map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.headline}
                                        </option>
                                    ))}
                            </select>
                            <span className="text-brand-muted mt-1 block">
                                Half of people see each version. The one more people book from stays on.
                            </span>
                        </label>
                        <button type="submit" className={button} disabled={card.processing}>
                            Add card
                        </button>
                    </form>
                </SectionCard>
            </div>
            <SectionCard title="Themes for tailored cards" className="mt-5">
                <p className="text-brand-muted text-sm">
                    Once a month (and weekly after a milestone), Claude writes each person a card from business facts SoldSolo holds, within these
                    themes. New themes start with you reviewing every card.
                </p>
                <ul className="mt-3 space-y-2 text-sm">
                    {angles.map((a) => (
                        <li key={a.id} className="flex flex-wrap items-center justify-between gap-2">
                            <span>
                                <span className="font-semibold">{a.name}</span> <span className="text-brand-muted">· {a.description}</span>
                            </span>
                            <label>
                                <span className="sr-only">How cards in {a.name} are shown</span>
                                <select
                                    className="border-brand-line rounded-lg border bg-white px-2 py-1.5"
                                    value={a.mode}
                                    onChange={(e) => router.put(`/admin/mcs/angles/${a.id}`, { mode: e.target.value }, { preserveScroll: true })}
                                >
                                    {Object.entries(MODES).map(([k, label]) => (
                                        <option key={k} value={k}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </li>
                    ))}
                </ul>
                <form
                    className="mt-4 grid gap-2 text-sm sm:grid-cols-[1fr_2fr_auto]"
                    onSubmit={(e) => {
                        e.preventDefault();
                        theme.post('/admin/mcs/angles', { preserveScroll: true, onSuccess: () => theme.reset() });
                    }}
                >
                    <label>
                        <span className="sr-only">Theme name</span>
                        <input
                            className={field}
                            placeholder="Theme name"
                            value={theme.data.name}
                            onChange={(e) => theme.setData('name', e.target.value)}
                        />
                    </label>
                    <label>
                        <span className="sr-only">What it offers</span>
                        <input
                            className={field}
                            placeholder="What it offers (outside real estate)"
                            value={theme.data.description}
                            onChange={(e) => theme.setData('description', e.target.value)}
                        />
                    </label>
                    <button type="submit" className={`${button} mt-1`}>
                        Add theme
                    </button>
                    <InputError message={theme.errors.description ?? theme.errors.name} />
                </form>
            </SectionCard>
            <SectionCard title={`Cards waiting for you (${queue.filter((q) => q.status === 'pending').length})`} className="mt-5">
                {queue.length === 0 ? (
                    <p className="text-brand-muted text-sm">Nothing waiting.</p>
                ) : (
                    <ul className="space-y-3">
                        {queue.map((q) => (
                            <QueueItem key={q.id} item={q} />
                        ))}
                    </ul>
                )}
            </SectionCard>
            <SectionCard title="Cards shown lately" className="mt-5">
                {recent.length === 0 ? (
                    <p className="text-brand-muted text-sm">None yet.</p>
                ) : (
                    <ul className="space-y-2 text-sm">
                        {recent.map((r, i) => (
                            <li key={i}>
                                <span className="font-medium">{r.headline}</span>{' '}
                                <span className="text-brand-muted">
                                    · {r.name} · {r.angle ?? 'general'} · {new Date(r.created_at).toLocaleDateString('en-AU')}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </SectionCard>
        </BackOfficeShell>
    );
}
