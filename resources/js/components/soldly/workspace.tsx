import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

/**
 * The shared building blocks for back-office work pages (Sprint 55.1, owner, 23 Dec 2026): one look for
 * agency and agent pages. Summary numbers, filter tabs, a list with a detail panel, small facts and
 * buttons. Pages use these instead of their own one-off styles.
 */

export const button =
    'border-brand-line hover:bg-brand-mint inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl border bg-white px-3.5 py-1.5 text-sm font-semibold disabled:opacity-60';
export const buttonPrimary =
    'bg-brand-green border-brand-green inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl border px-3.5 py-1.5 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-60';
export const buttonDanger =
    'inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl border border-red-200 bg-white px-3.5 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-60';

export interface Stat {
    label: string;
    value: string | number;
    tone?: 'normal' | 'alert';
}

/** A row of small summary numbers at the top of a page. */
export function StatStrip({ stats, className }: { stats: Stat[]; className?: string }) {
    return (
        <dl className={cn('mb-5 grid grid-cols-2 gap-3 md:grid-cols-4', className)}>
            {stats.map((s) => (
                <div key={s.label} className="border-brand-line rounded-2xl border bg-white px-4 py-3">
                    <dt className="text-brand-muted text-xs">{s.label}</dt>
                    <dd className={cn('mt-0.5 text-xl font-bold tracking-tight', s.tone === 'alert' && 'text-red-700')}>{s.value}</dd>
                </div>
            ))}
        </dl>
    );
}

export interface Tab<K extends string> {
    key: K;
    label: string;
    count?: number;
}

/** Pill tabs with counts. One style everywhere. */
export function FilterTabs<K extends string>({
    tabs,
    value,
    onChange,
    label,
}: {
    tabs: Tab<K>[];
    value: K;
    onChange: (key: K) => void;
    label: string;
}) {
    return (
        <div role="group" aria-label={label} className="flex flex-wrap gap-2">
            {tabs.map((t) => (
                <button
                    key={t.key}
                    type="button"
                    aria-pressed={t.key === value}
                    onClick={() => onChange(t.key)}
                    className={cn(
                        'min-h-9 rounded-full border px-3.5 text-sm font-semibold',
                        t.key === value ? 'border-brand-ink bg-brand-ink text-white' : 'border-brand-line hover:bg-brand-mint bg-white',
                    )}
                >
                    {t.label}
                    {t.count !== undefined && <span className={cn('ml-1.5', t.key === value ? 'text-white/80' : 'text-brand-muted')}>{t.count}</span>}
                </button>
            ))}
        </div>
    );
}

/** The bar under the header: tabs on the left, filters on the right. */
export function Toolbar({ children, end }: { children: ReactNode; end?: ReactNode }) {
    return (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div className="flex flex-wrap items-center gap-2">{children}</div>
            {end && <div className="flex flex-wrap items-center gap-2">{end}</div>}
        </div>
    );
}

/** A list on the left and the chosen item in full on the right; stacked on small screens. */
export function MasterDetail({
    list,
    detail,
    listWidth = 'lg:grid-cols-[minmax(0,440px)_1fr]',
}: {
    list: ReactNode;
    detail: ReactNode;
    listWidth?: string;
}) {
    return (
        <div className={cn('grid items-start gap-4', listWidth)}>
            <div className="min-w-0">{list}</div>
            <div className="min-w-0 lg:sticky lg:top-4">{detail}</div>
        </div>
    );
}

export type PillTone = 'seller' | 'buyer' | 'message' | 'green' | 'amber' | 'red' | 'grey';

const pillTones: Record<PillTone, string> = {
    seller: 'bg-orange-100 text-orange-900',
    buyer: 'bg-brand-mint text-brand-green-dark',
    message: 'bg-violet-100 text-violet-900',
    green: 'bg-brand-mint text-brand-green-dark',
    amber: 'bg-amber-100 text-amber-900',
    red: 'bg-red-100 text-red-800',
    grey: 'bg-gray-100 text-gray-700',
};

export function Pill({ tone, children, className }: { tone: PillTone; children: ReactNode; className?: string }) {
    return (
        <span className={cn('inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold', pillTones[tone], className)}>
            {children}
        </span>
    );
}

/** A small labelled fact, shown in a row of three in detail panels. */
export function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="bg-brand-cream min-w-0 rounded-xl px-3 py-2.5">
            <p className="text-brand-muted text-xs">{label}</p>
            <p className="mt-0.5 font-semibold [overflow-wrap:anywhere]">{children}</p>
        </div>
    );
}

/** Initials in a circle. */
export function Initials({ name, size = 'md' }: { name: string; size?: 'md' | 'lg' }) {
    const letters =
        name
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((w) => w[0]?.toUpperCase())
            .join('') || '?';
    return (
        <span
            aria-hidden
            className={cn(
                'bg-brand-mint text-brand-green-dark inline-flex shrink-0 items-center justify-center rounded-full font-bold',
                size === 'lg' ? 'size-12 text-base' : 'size-9 text-xs',
            )}
        >
            {letters}
        </span>
    );
}

/** The panel that holds the chosen item. */
export function DetailCard({ children, label }: { children: ReactNode; label: string }) {
    return (
        <section aria-label={label} className="border-brand-line rounded-2xl border bg-white p-5 md:p-6">
            {children}
        </section>
    );
}

/** A quiet line at the bottom of a page: a setting and where to change it. */
export function PageNote({ children }: { children: ReactNode }) {
    return <div className="border-brand-line text-brand-muted mt-8 border-t pt-3 text-xs">{children}</div>;
}
