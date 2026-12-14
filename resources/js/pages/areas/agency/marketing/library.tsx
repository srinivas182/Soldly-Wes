import { router } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { useState } from 'react';

import { FlashStatus } from '@/components/soldly/flash-status';
import { MarketingTabs } from '@/components/soldly/marketing-tabs';
import { PageHeader } from '@/components/soldly/page-header';
import BackOfficeShell from '@/layouts/back-office-shell';

export type LibraryTemplate = {
    id: number;
    kind: string;
    kind_label: string;
    name: string;
    description: string | null;
    style: string | null;
    by: string;
    price_cents: number;
    installed: boolean;
    rating: number | null;
    ratings: number;
    installs: number;
    my_rating: number | null;
    new: boolean;
};

type Props = {
    templates: LibraryTemplate[];
    filters: { kind: string; style: string; price: string; new: boolean };
    kinds: { key: string; label: string }[];
    styles: string[];
    hasListing: boolean;
};

const field = 'border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2 text-sm';
const button = 'bg-brand-ink inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-white';
const outline = 'border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium';

export function price(cents: number): string {
    return cents === 0 ? 'Free' : `$${(cents / 100).toFixed(cents % 100 === 0 ? 0 : 2)}`;
}

function Rate({ template }: { template: LibraryTemplate }) {
    const [value, setValue] = useState(template.my_rating ?? 0);
    return (
        <fieldset className="mt-2">
            <legend className="text-brand-muted text-xs">{template.my_rating ? 'Your rating' : 'Rate it'}</legend>
            <div className="flex gap-0.5">
                {[1, 2, 3, 4, 5].map((n) => (
                    <button
                        key={n}
                        type="button"
                        aria-label={`${n} star${n === 1 ? '' : 's'}`}
                        aria-pressed={value >= n}
                        className="inline-flex size-9 items-center justify-center"
                        onClick={() => {
                            setValue(n);
                            router.post(`/agency/marketing/library/${template.id}/rate`, { rating: n }, { preserveScroll: true });
                        }}
                    >
                        <Star className={`size-5 ${value >= n ? 'fill-amber-400 text-amber-500' : 'text-brand-muted'}`} aria-hidden="true" />
                    </button>
                ))}
            </div>
        </fieldset>
    );
}

/** "Brand and marketing" → Library (Sprint 12.3). */
export default function LibraryPage({ templates, filters, kinds, styles, hasListing }: Props) {
    const [preview, setPreview] = useState<LibraryTemplate | null>(null);
    const filter = (next: Partial<Props['filters']>) => {
        const f = { ...filters, ...next };
        router.get('/agency/marketing/library', Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v !== false)), {
            preserveScroll: true,
        });
    };

    return (
        <BackOfficeShell area="agency" title="Template library">
            <PageHeader
                title="Brand and marketing"
                description="New designs for your pieces, from SoldSolo and designers we've checked. Every one uses your brand kit."
            />
            <MarketingTabs current="Library" />
            <FlashStatus />
            <div className="mb-5 grid gap-3 sm:grid-cols-4">
                <label className="block text-sm font-medium">
                    Piece
                    <select className={field} value={filters.kind} onChange={(e) => filter({ kind: e.target.value })}>
                        <option value="">All</option>
                        {kinds.map((k) => (
                            <option key={k.key} value={k.key}>
                                {k.label}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="block text-sm font-medium">
                    Style
                    <select className={field} value={filters.style} onChange={(e) => filter({ style: e.target.value })}>
                        <option value="">All</option>
                        {styles.map((s) => (
                            <option key={s} value={s}>
                                {s}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="block text-sm font-medium">
                    Price
                    <select className={field} value={filters.price} onChange={(e) => filter({ price: e.target.value })}>
                        <option value="">Free and paid</option>
                        <option value="free">Free</option>
                        <option value="paid">Paid</option>
                    </select>
                </label>
                <label className="flex items-end gap-2 pb-2 text-sm">
                    <input type="checkbox" className="size-4" checked={filters.new} onChange={(e) => filter({ new: e.target.checked })} />
                    New this month
                </label>
            </div>
            {templates.length === 0 ? (
                <p className="bg-brand-cream rounded-xl p-4 text-sm">No templates match. Try clearing a filter.</p>
            ) : (
                <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {templates.map((t) => (
                        <li key={t.id} className="border-brand-line flex flex-col rounded-2xl border bg-white p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="font-semibold">
                                        {t.name}
                                        {t.new && (
                                            <span className="bg-tone-green-bg text-tone-green-fg ml-2 rounded-full px-2 py-0.5 text-xs font-medium">
                                                New
                                            </span>
                                        )}
                                    </p>
                                    <p className="text-brand-muted text-xs">
                                        {t.kind_label} · by {t.by}
                                    </p>
                                </div>
                                <p className="font-semibold">
                                    {price(t.price_cents)}
                                    {t.price_cents > 0 && <span className="text-sm"> + GST</span>}
                                </p>
                            </div>
                            {t.description && <p className="mt-2 text-sm">{t.description}</p>}
                            <p className="text-brand-muted mt-2 text-xs">
                                {t.rating !== null ? `${t.rating} out of 5 from ${t.ratings} agenc${t.ratings === 1 ? 'y' : 'ies'}` : 'Not rated yet'}{' '}
                                · added by {t.installs}
                            </p>
                            <div className="mt-auto flex flex-wrap gap-2 pt-3">
                                {hasListing && (
                                    <button type="button" className={outline} onClick={() => setPreview(t)}>
                                        Preview <span className="sr-only">{t.name}</span>
                                    </button>
                                )}
                                {t.installed ? (
                                    <span className="text-tone-green-fg inline-flex min-h-11 items-center text-sm font-medium">Added</span>
                                ) : t.price_cents === 0 ? (
                                    <button
                                        type="button"
                                        className={button}
                                        onClick={() => router.post(`/agency/marketing/library/${t.id}/add`, {}, { preserveScroll: true })}
                                    >
                                        Add <span className="sr-only">{t.name}</span>
                                    </button>
                                ) : (
                                    <button type="button" className={button} onClick={() => router.post(`/agency/marketing/library/${t.id}/buy`)}>
                                        Buy for {price(t.price_cents)} + GST <span className="sr-only">{t.name}</span>
                                    </button>
                                )}
                            </div>
                            {t.installed && <Rate template={t} />}
                        </li>
                    ))}
                </ul>
            )}
            {preview && (
                <section aria-label={`Preview of ${preview.name}`} className="border-brand-line mt-6 rounded-2xl border bg-white p-4">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="font-semibold">{preview.name} on your latest listing, in your brand</h2>
                        <button type="button" className={outline} onClick={() => setPreview(null)}>
                            Close preview
                        </button>
                    </div>
                    {preview.kind === 'social' ? (
                        <img
                            src={`/agency/marketing/templates/${preview.id}/preview`}
                            alt={`Preview of ${preview.name}`}
                            className="mx-auto max-h-[70vh]"
                        />
                    ) : (
                        <iframe
                            src={`/agency/marketing/templates/${preview.id}/preview`}
                            title={`Preview of ${preview.name}`}
                            className="h-[70vh] w-full rounded-xl border"
                            sandbox={preview.kind === 'email' ? '' : undefined}
                        />
                    )}
                </section>
            )}
            <p className="text-brand-muted mt-6 text-xs">
                Paid templates are a one-off price, plus GST, for every listing your agency has. A tax invoice is emailed to you.
            </p>
        </BackOfficeShell>
    );
}
