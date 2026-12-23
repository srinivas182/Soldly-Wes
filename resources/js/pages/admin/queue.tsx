import { router } from '@inertiajs/react';
import { CheckCircle2, ExternalLink, ListChecks } from 'lucide-react';
import { useMemo, useState } from 'react';

import { EmptyState } from '@/components/soldly/empty-state';
import { PageHeader } from '@/components/soldly/page-header';
import {
    button,
    buttonPrimary,
    DetailCard,
    Fact,
    FilterTabs,
    MasterDetail,
    Pill,
    type PillTone,
    StatStrip,
    Toolbar,
} from '@/components/soldly/workspace';
import BackOfficeShell from '@/layouts/back-office-shell';
import { cn } from '@/lib/utils';

export interface QueueItem {
    key: string;
    group: string;
    kind: string;
    title: string;
    detail: string;
    since: string | null;
    due: string | null;
    state: 'overdue' | 'today' | 'soon' | 'later';
    href: string;
    todo: string;
    facts: { label: string; value: string }[];
    agency_id: number | null;
    action: { label: string; url: string } | null;
    assignee: { id: number; name: string } | null;
}

interface QueueProps {
    items: QueueItem[];
    groups: Record<string, string>;
    staff: { id: number; name: string }[];
    me: number;
}

const DAY = 86_400_000;

/** "Overdue by 2 days", "Due today", "3 days left": how the due date reads. */
export function dueLabel(item: Pick<QueueItem, 'due' | 'state'>, now = Date.now()): string {
    if (!item.due) return 'No date';
    const days = Math.round(Math.abs(new Date(item.due).getTime() - now) / DAY);
    if (item.state === 'overdue') return days <= 1 ? 'Overdue by 1 day' : `Overdue by ${days} days`;
    if (item.state === 'today') return 'Due today';
    return days <= 1 ? 'Due tomorrow' : `${days} days left`;
}

export const dueTone: Record<QueueItem['state'], PillTone> = { overdue: 'red', today: 'amber', soon: 'amber', later: 'grey' };

const KIND_LABELS: Record<string, string> = {
    licence: 'Licence check',
    brief_licence: 'Buyer’s agent licence',
    enquiry: 'Enquiry',
    demo: 'Demo',
    report: 'Report',
    review: 'Reported review',
    dispute: 'Get Help problem',
    payment: 'Payment',
    website: 'Website request',
    app: 'App review',
    template: 'Template review',
};

const PAGE_NAMES: Record<string, string> = {
    '/admin/agencies?filter=licence': 'Agencies',
    '/admin/enquiries': 'Enquiries and demos',
    '/admin/trust': 'Trust and safety',
    '/admin/marketplace': 'Get Help marketplace',
    '/admin/billing': 'Billing and payments',
    '/admin/website-requests': 'Website requests',
    '/admin/developers': 'Apps and developers',
    '/admin/templates': 'Design and templates',
};

/** Everything waiting for a person at HQ, in one list (Sprint 59.2). */
export default function WorkQueue({ items, groups, staff, me }: QueueProps) {
    const [group, setGroup] = useState<string>('all');
    const [mine, setMine] = useState(false);
    const [q, setQ] = useState('');
    const [chosen, setChosen] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const shown = useMemo(() => {
        const words = q.trim().toLowerCase();
        return items.filter(
            (i) =>
                (group === 'all' || i.group === group) &&
                (!mine || i.assignee?.id === me) &&
                (words === '' || `${i.title} ${i.detail}`.toLowerCase().includes(words)),
        );
    }, [items, group, mine, me, q]);
    const current = shown.find((i) => i.key === chosen) ?? shown[0] ?? null;
    const overdue = items.filter((i) => i.state === 'overdue').length;

    const choose = (key: string) => {
        setChosen(key);
        if (window.matchMedia?.('(max-width: 1023px)').matches) {
            document.getElementById('queue-detail')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };
    const assign = (key: string, userId: number | null) =>
        router.post(
            '/admin/queue/assign',
            { key, user_id: userId },
            { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );

    return (
        <BackOfficeShell area="admin" title="Work queue">
            <PageHeader
                title="Work queue"
                description="Everything that needs a person at HQ, most urgent first. Each item says what to do and by when."
            />
            <StatStrip
                stats={[
                    { label: 'Waiting', value: items.length },
                    { label: 'Overdue', value: overdue, tone: overdue > 0 ? 'alert' : 'normal' },
                    { label: 'Due today', value: items.filter((i) => i.state === 'today').length },
                    { label: 'Looked after by you', value: items.filter((i) => i.assignee?.id === me).length },
                ]}
            />
            <Toolbar
                end={
                    <>
                        <label className="sr-only" htmlFor="queue-search">
                            Search the queue
                        </label>
                        <input
                            id="queue-search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search the queue"
                            className="border-brand-line min-h-10 w-56 rounded-xl border bg-white px-3 text-sm"
                        />
                        <button
                            type="button"
                            className={cn(button, mine && 'border-brand-ink bg-brand-ink hover:bg-brand-ink text-white')}
                            aria-pressed={mine}
                            onClick={() => setMine(!mine)}
                        >
                            Looked after by me
                        </button>
                    </>
                }
            >
                <FilterTabs
                    label="Show"
                    value={group}
                    onChange={setGroup}
                    tabs={[
                        { key: 'all', label: 'All', count: items.length },
                        ...Object.entries(groups)
                            .map(([key, label]) => ({ key, label, count: items.filter((i) => i.group === key).length }))
                            .filter((t) => t.count > 0),
                    ]}
                />
            </Toolbar>

            {items.length === 0 ? (
                <EmptyState icon={CheckCircle2} title="Nothing waiting">
                    Licences, enquiries, reports, payments and requests show here when someone needs to act.
                </EmptyState>
            ) : (
                <MasterDetail
                    listWidth="lg:grid-cols-[minmax(0,400px)_1fr]"
                    list={
                        <ul className="border-brand-line grid grid-cols-1 gap-1 rounded-2xl border bg-white p-2" aria-label="Waiting">
                            {shown.length === 0 && <li className="text-brand-muted p-4 text-sm">Nothing matches.</li>}
                            {shown.map((i) => (
                                <li key={i.key}>
                                    <button
                                        type="button"
                                        onClick={() => choose(i.key)}
                                        aria-current={current?.key === i.key ? 'true' : undefined}
                                        className={cn(
                                            'hover:bg-brand-cream w-full rounded-xl px-3.5 py-3 text-left',
                                            current?.key === i.key && 'bg-brand-mint/60 ring-brand-green ring-2',
                                        )}
                                    >
                                        <span className="flex items-start justify-between gap-3">
                                            <span className="min-w-0 font-semibold">{i.title}</span>
                                            <Pill tone={dueTone[i.state]} className="shrink-0">
                                                {dueLabel(i)}
                                            </Pill>
                                        </span>
                                        <span className="text-brand-muted mt-0.5 block truncate text-sm">{i.detail}</span>
                                        {i.assignee && (
                                            <span className="text-brand-muted mt-1 block text-xs">
                                                With {i.assignee.id === me ? 'you' : i.assignee.name}
                                            </span>
                                        )}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    }
                    detail={
                        <div id="queue-detail">
                            {current && (
                                <DetailCard label={current.title}>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <Pill tone="amber">{KIND_LABELS[current.kind] ?? current.kind}</Pill>
                                            <h2 className="font-display mt-2 text-2xl font-bold">{current.title}</h2>
                                            <p className="text-brand-muted mt-1 text-sm">{current.detail}</p>
                                        </div>
                                        <Pill tone={dueTone[current.state]}>{dueLabel(current)}</Pill>
                                    </div>
                                    {current.facts.length > 0 && (
                                        <div className="mt-5 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                            {current.facts.map((f) => (
                                                <Fact key={f.label} label={f.label}>
                                                    {f.value}
                                                </Fact>
                                            ))}
                                        </div>
                                    )}
                                    <div className="mt-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3">
                                        <p className="font-semibold">What to do</p>
                                        <p className="text-brand-muted mt-1 text-sm">{current.todo}</p>
                                    </div>
                                    <div className="border-brand-line mt-6 flex flex-wrap items-center gap-2 border-t pt-5">
                                        {current.action && (
                                            <button
                                                type="button"
                                                className={buttonPrimary}
                                                disabled={busy}
                                                onClick={() =>
                                                    router.post(
                                                        current.action!.url,
                                                        {},
                                                        { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                                                    )
                                                }
                                            >
                                                {current.action.label}
                                            </button>
                                        )}
                                        <a href={current.href} className={current.action ? button : buttonPrimary}>
                                            Open {PAGE_NAMES[current.href] ?? 'the page'}
                                            <ExternalLink className="size-4" aria-hidden />
                                        </a>
                                        {current.agency_id && (
                                            <a href={`/admin/agencies?agency=${current.agency_id}`} className={button}>
                                                See the agency
                                            </a>
                                        )}
                                        <span className="grow" />
                                        <label className="sr-only" htmlFor="queue-assign">
                                            Who looks after it
                                        </label>
                                        <select
                                            id="queue-assign"
                                            className="border-brand-line min-h-10 rounded-xl border bg-white px-3 text-sm"
                                            value={current.assignee?.id ?? ''}
                                            disabled={busy}
                                            onChange={(e) => assign(current.key, e.target.value === '' ? null : Number(e.target.value))}
                                        >
                                            <option value="">Nobody yet</option>
                                            {staff.map((s) => (
                                                <option key={s.id} value={s.id}>
                                                    {s.id === me ? `${s.name} (me)` : s.name}
                                                </option>
                                            ))}
                                        </select>
                                        {current.assignee?.id !== me && (
                                            <button type="button" className={button} disabled={busy} onClick={() => assign(current.key, me)}>
                                                <ListChecks className="size-4" aria-hidden />
                                                Take it
                                            </button>
                                        )}
                                    </div>
                                </DetailCard>
                            )}
                        </div>
                    }
                />
            )}
        </BackOfficeShell>
    );
}
