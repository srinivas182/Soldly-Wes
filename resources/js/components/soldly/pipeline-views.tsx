import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { type ReactNode, useState } from 'react';

export interface SavedView {
    id: number;
    name: string;
    filters: Record<string, string | number>;
    agency: boolean;
}

type Filters = Record<string, string | number | boolean | undefined>;

const same = (a: Filters, b: Filters) => {
    const keys = ['agent', 'office', 'source', 'preset'];
    return keys.every((k) => String(a[k] ?? '') === String(b[k] ?? ''));
};

/**
 * Views above the board (Sprint 50.9): All, the built-in views and saved ones as tabs. Save the filters you have now
 * as a view for yourself, or (principals and admins) for the whole agency.
 */
export function PipelineViews({
    base,
    filters,
    presets,
    views,
    canShare,
    end,
}: {
    end?: ReactNode;
    base: string;
    filters: Filters;
    presets: Record<string, string>;
    views: SavedView[];
    canShare: boolean;
}) {
    const [saving, setSaving] = useState(false);
    const [name, setName] = useState('');
    const [agency, setAgency] = useState(false);
    const go = (f: Filters) =>
        router.get(base, Object.fromEntries(Object.entries({ view: filters.view, ...f }).filter(([, v]) => v !== undefined && v !== '')), {
            preserveScroll: true,
        });
    const chip = (active: boolean) =>
        `inline-flex min-h-9 shrink-0 items-center gap-1 rounded-full border px-3 text-sm font-medium ${active ? 'bg-brand-ink border-brand-ink text-white' : 'border-brand-line bg-white hover:bg-brand-mint'}`;
    const none = !filters.preset && !filters.agent && !filters.office && !filters.source;

    return (
        <nav aria-label="Views" className="mb-4">
            {/* Sprint 56.1: views on the left and the filters on the right, in one row. */}
            <div className="flex flex-wrap items-center justify-between gap-2">
                <ul className="-mx-1 flex min-w-0 gap-2 overflow-x-auto px-1 pb-1">
                    <li>
                        <button type="button" className={chip(none)} aria-current={none ? 'true' : undefined} onClick={() => go({})}>
                            All
                        </button>
                    </li>
                    {Object.entries(presets).map(([k, v]) => {
                        const active = filters.preset === k && !filters.agent && !filters.office && !filters.source;
                        return (
                            <li key={k}>
                                <button
                                    type="button"
                                    className={chip(active)}
                                    aria-current={active ? 'true' : undefined}
                                    onClick={() => go({ preset: k })}
                                >
                                    {v}
                                </button>
                            </li>
                        );
                    })}
                    {views.map((v) => {
                        const active = same(filters, v.filters);
                        return (
                            <li key={v.id} className="flex shrink-0 items-center">
                                <button
                                    type="button"
                                    className={chip(active)}
                                    aria-current={active ? 'true' : undefined}
                                    onClick={() => go(v.filters)}
                                >
                                    {v.name}
                                    {v.agency && <span className="text-xs opacity-75">· agency</span>}
                                </button>
                                {(!v.agency || canShare) && (
                                    <button
                                        type="button"
                                        aria-label={`Remove the view ${v.name}`}
                                        className="text-brand-muted hover:text-brand-ink ml-0.5 rounded-full p-1"
                                        onClick={() => router.delete(`${base}/views/${v.id}`, { preserveScroll: true })}
                                    >
                                        <X className="size-3.5" aria-hidden="true" />
                                    </button>
                                )}
                            </li>
                        );
                    })}
                    <li>
                        <button
                            type="button"
                            className="text-brand-green min-h-9 shrink-0 px-2 text-sm font-semibold underline"
                            aria-expanded={saving}
                            onClick={() => setSaving((s) => !s)}
                        >
                            Save this view
                        </button>
                    </li>
                </ul>
                {end && <div className="flex flex-wrap items-center gap-2 text-sm">{end}</div>}
            </div>
            {saving && (
                <form
                    className="mt-2 flex flex-wrap items-end gap-2 text-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post(
                            `${base}/views`,
                            {
                                name,
                                agency,
                                filters: {
                                    agent: filters.agent,
                                    office: filters.office,
                                    source: filters.source,
                                    view: filters.view,
                                    preset: filters.preset,
                                },
                            },
                            { preserveScroll: true, onSuccess: () => (setSaving(false), setName('')) },
                        );
                    }}
                >
                    <label className="font-medium">
                        Name
                        <input
                            className="border-brand-line mt-1 block rounded-lg border bg-white px-3 py-1.5"
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            maxLength={60}
                            required
                            placeholder="e.g. Hillcrest sellers"
                        />
                    </label>
                    {canShare && (
                        <label className="flex items-center gap-2 pb-2">
                            <input type="checkbox" checked={agency} onChange={(e) => setAgency(e.target.checked)} /> For the whole agency
                        </label>
                    )}
                    <button type="submit" className="bg-brand-green rounded-lg px-3 py-1.5 font-semibold text-white">
                        Save
                    </button>
                </form>
            )}
        </nav>
    );
}
