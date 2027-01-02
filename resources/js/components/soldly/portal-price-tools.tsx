import { router } from '@inertiajs/react';
import { Check, Download, ExternalLink, Loader2, Sparkles, Upload, X } from 'lucide-react';
import { useRef, useState } from 'react';

import type { PortalPriceRow } from '@/components/soldly/portal-price-table';
import { SectionCard } from '@/components/soldly/section-card';

export interface PriceablePortal {
    key: string;
    name: string;
    price_page_url?: string | null;
    checked?: string | null;
}

export interface PortalPriceSuggestion {
    id: number;
    portal: string;
    current_cents: number | null;
    suggested_cents: number;
    covers: string | null;
    quote: string;
    source_url: string;
    found: string;
}

type ImportResult = { rows: PortalPriceRow[]; errors: { line: number; message: string }[] };

const button =
    'border-brand-line inline-flex min-h-11 items-center gap-1.5 rounded-full border bg-white px-4 text-sm font-semibold disabled:opacity-50';
const primary = 'bg-brand-ink inline-flex min-h-11 items-center gap-1.5 rounded-full px-5 text-sm font-semibold text-white disabled:opacity-50';
const money = (cents: number | null) =>
    cents === null ? 'no price yet' : `$${(cents / 100).toLocaleString('en-AU', { minimumFractionDigits: cents % 100 === 0 ? 0 : 2 })}`;
const rowKey = (r: PortalPriceRow) => [r.portal_key, r.postcode_from, r.postcode_to, r.price_from, r.price_to, r.package_slug].join('|');

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/**
 * HQ's portal price tools (Sprint 75.3, minutes of 2 Jan 2027): download the prices as CSV, upload CSV or Excel with a
 * preview before saving, each portal's public price page, and the AI price check with suggestions HQ accepts or ignores.
 */
export function PortalPriceTools({
    prices,
    priceable,
    suggestions,
}: {
    prices: PortalPriceRow[];
    priceable: PriceablePortal[];
    suggestions: PortalPriceSuggestion[];
}) {
    const file = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const [message, setMessage] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);
    const [preview, setPreview] = useState<ImportResult | null>(null);
    const [pages, setPages] = useState<Record<string, string>>(() => Object.fromEntries(priceable.map((p) => [p.key, p.price_page_url ?? ''])));
    const names = Object.fromEntries(priceable.map((p) => [p.key, p.name]));

    const upload = async (chosen: File | undefined) => {
        if (!chosen) {
            return;
        }
        setBusy('Reading your file…');
        setMessage(null);
        setPreview(null);
        const data = new FormData();
        data.append('file', chosen);
        try {
            const response = await fetch('/admin/private-selling/portal-prices/import', {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: data,
            });
            const json = await response.json();
            if (!response.ok) {
                setMessage({ tone: 'error', text: json.errors?.file?.[0] ?? json.message ?? 'That file could not be read.' });
                return;
            }
            setPreview(json as ImportResult);
        } catch {
            setMessage({ tone: 'error', text: 'Could not upload the file. Check your connection and try again.' });
        } finally {
            setBusy(null);
        }
    };

    const before = new Map(prices.map((r) => [rowKey(r), r]));
    const after = new Map((preview?.rows ?? []).map((r) => [rowKey(r), r]));
    const added = (preview?.rows ?? []).filter((r) => !before.has(rowKey(r)));
    const changed = (preview?.rows ?? []).filter((r) => {
        const old = before.get(rowKey(r));
        return old !== undefined && (old.amount_cents !== r.amount_cents || (old.note ?? null) !== (r.note ?? null));
    });
    const removed = prices.filter((r) => !after.has(rowKey(r)));

    const saveImport = () => {
        if (!preview) {
            return;
        }
        router.put(
            '/admin/private-selling/portal-prices',
            { rows: preview.rows.map((r) => ({ ...r })) },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setMessage({
                        tone: 'ok',
                        text: `Saved ${preview.rows.length} ${preview.rows.length === 1 ? 'price' : 'prices'} from your file.`,
                    });
                    setPreview(null);
                },
            },
        );
    };

    const check = async () => {
        setBusy('Checking the price pages with AI. This takes 30 seconds to a minute for each portal…');
        setMessage(null);
        try {
            const response = await fetch('/admin/private-selling/portal-prices/check', {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await response.json();
            if (!response.ok) {
                setMessage({ tone: 'error', text: json.message ?? 'The check could not run. Please try again.' });
                return;
            }
            const parts: string[] = [];
            parts.push(json.checked.length > 0 ? `Checked ${json.checked.join(', ')}.` : 'No portal was checked.');
            parts.push(
                json.suggested === 0
                    ? 'No price changes found.'
                    : `${json.suggested} ${json.suggested === 1 ? 'suggestion' : 'suggestions'} to review below.`,
            );
            if (json.skipped.length > 0) parts.push(`Add a price page link to check ${json.skipped.join(', ')}.`);
            if (json.problems.length > 0) parts.push(json.problems.join(' '));
            setMessage({ tone: json.problems.length > 0 ? 'error' : 'ok', text: parts.join(' ') });
            router.reload({ only: ['suggestions', 'priceable', 'prices'] });
        } catch {
            setMessage({ tone: 'error', text: 'Could not reach the server. Check your connection and try again.' });
        } finally {
            setBusy(null);
        }
    };

    return (
        <SectionCard title="Upload prices and check them with AI">
            <div className="space-y-6">
                <section aria-labelledby="sheet-title" className="space-y-3">
                    <h3 id="sheet-title" className="font-semibold">
                        Prices from a spreadsheet
                    </h3>
                    <p className="text-brand-muted text-sm">
                        Download the current prices, change them in Excel or any spreadsheet (one row per price), then upload the file. You see what
                        changes before anything is saved.
                    </p>
                    <div className="flex flex-wrap gap-3">
                        <a href="/admin/private-selling/portal-prices/download" className={button}>
                            <Download className="size-4" aria-hidden="true" /> Download current prices (CSV)
                        </a>
                        <input
                            ref={file}
                            type="file"
                            accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            className="sr-only"
                            aria-label="Choose a CSV or Excel file of portal prices"
                            onChange={(e) => {
                                void upload(e.target.files?.[0]);
                                e.target.value = '';
                            }}
                        />
                        <button type="button" className={button} disabled={busy !== null} onClick={() => file.current?.click()}>
                            <Upload className="size-4" aria-hidden="true" /> Upload CSV or Excel
                        </button>
                    </div>

                    {preview && (
                        <div className="border-brand-line space-y-3 rounded-xl border bg-white p-4" aria-labelledby="preview-title">
                            <h4 id="preview-title" className="font-semibold">
                                Check before you save
                            </h4>
                            <ul className="flex flex-wrap gap-2 text-sm">
                                <li className="bg-tone-green-bg text-tone-green-fg rounded-full px-3 py-1">{added.length} new</li>
                                <li className="bg-tone-blue-bg text-tone-blue-fg rounded-full px-3 py-1">{changed.length} changed</li>
                                <li className="bg-tone-orange-bg text-tone-orange-fg rounded-full px-3 py-1">{removed.length} removed</li>
                                <li className="bg-tone-red-bg text-tone-red-fg rounded-full px-3 py-1">
                                    {preview.errors.length} {preview.errors.length === 1 ? 'row' : 'rows'} with a problem
                                </li>
                            </ul>
                            {changed.length > 0 && (
                                <ul className="space-y-1 text-sm">
                                    {changed.slice(0, 20).map((r) => (
                                        <li key={rowKey(r)}>
                                            {names[r.portal_key] ?? r.portal_key}
                                            {r.postcode_from !== null || r.postcode_to !== null
                                                ? `, postcodes ${r.postcode_from ?? ''} to ${r.postcode_to ?? ''}`
                                                : ''}
                                            : {money(before.get(rowKey(r))?.amount_cents ?? null)} → <strong>{money(r.amount_cents)}</strong> before
                                            GST
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {preview.errors.length > 0 && (
                                <div className="bg-tone-red-bg text-tone-red-fg rounded-xl p-3 text-sm" role="alert">
                                    <p className="font-semibold">Fix these rows in your file and upload it again, or save the rest without them:</p>
                                    <ul className="mt-1 list-disc pl-5">
                                        {preview.errors.slice(0, 20).map((e) => (
                                            <li key={e.line}>
                                                Row {e.line}: {e.message}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                            <p className="text-sm">Saving replaces all extra portal prices with the {preview.rows.length} good rows in your file.</p>
                            <div className="flex flex-wrap gap-3">
                                <button type="button" className={primary} disabled={preview.rows.length === 0} onClick={saveImport}>
                                    Save {preview.rows.length} {preview.rows.length === 1 ? 'price' : 'prices'}
                                </button>
                                <button type="button" className={button} onClick={() => setPreview(null)}>
                                    Cancel
                                </button>
                            </div>
                        </div>
                    )}
                </section>

                <section aria-labelledby="ai-check-title" className="space-y-3">
                    <h3 id="ai-check-title" className="flex items-center gap-2 font-semibold">
                        <Sparkles className="size-4" aria-hidden="true" /> Check latest prices with AI
                    </h3>
                    <p className="text-brand-muted text-sm">
                        Your prices stay what sellers pay. The AI reads each portal&apos;s public price page and suggests a change only when the
                        page&apos;s own words show a different price. You accept or ignore each one.
                    </p>
                    <form
                        className="space-y-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.put(
                                '/admin/private-selling/portal-price-pages',
                                { pages },
                                { preserveScroll: true, onSuccess: () => setMessage({ tone: 'ok', text: 'Price page links saved.' }) },
                            );
                        }}
                    >
                        {priceable.map((p) => (
                            <div key={p.key} className="grid items-center gap-2 sm:grid-cols-[10rem_1fr_10rem]">
                                <label htmlFor={`page-${p.key}`} className="text-sm font-medium">
                                    {p.name} price page
                                </label>
                                <input
                                    id={`page-${p.key}`}
                                    type="url"
                                    inputMode="url"
                                    placeholder="https://"
                                    className="border-brand-line min-h-11 rounded-lg border bg-white px-3 text-sm"
                                    value={pages[p.key] ?? ''}
                                    onChange={(e) => setPages((x) => ({ ...x, [p.key]: e.target.value }))}
                                />
                                <span className="text-brand-muted text-sm">{p.checked ? `Checked ${p.checked}` : 'Not checked yet'}</span>
                            </div>
                        ))}
                        <div className="flex flex-wrap gap-3 pt-1">
                            <button type="submit" className={button}>
                                Save links
                            </button>
                            <button type="button" className={primary} disabled={busy !== null} onClick={() => void check()}>
                                <Sparkles className="size-4" aria-hidden="true" /> Check latest prices with AI
                            </button>
                        </div>
                    </form>

                    {suggestions.length > 0 && (
                        <ul className="space-y-3" aria-label="AI suggestions">
                            {suggestions.map((s) => (
                                <li key={s.id} className="border-brand-line rounded-xl border bg-white p-4 text-sm">
                                    <p className="font-semibold">
                                        {s.portal}: {money(s.current_cents)} → {money(s.suggested_cents)} before GST
                                    </p>
                                    {s.covers && <p className="text-brand-muted">For: {s.covers}</p>}
                                    <blockquote className="border-brand-line mt-2 border-l-4 pl-3 italic">“{s.quote}”</blockquote>
                                    <p className="text-brand-muted mt-1">
                                        Found {s.found} on{' '}
                                        <a
                                            href={s.source_url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-brand-green inline-flex items-center gap-1 underline"
                                        >
                                            the price page <ExternalLink className="size-3.5" aria-hidden="true" />
                                            <span className="sr-only">(opens in a new tab)</span>
                                        </a>
                                    </p>
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            className={primary}
                                            onClick={() =>
                                                router.post(
                                                    `/admin/private-selling/portal-price-suggestions/${s.id}/accept`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Check className="size-4" aria-hidden="true" /> Use {money(s.suggested_cents)}
                                        </button>
                                        <button
                                            type="button"
                                            className={button}
                                            onClick={() =>
                                                router.post(
                                                    `/admin/private-selling/portal-price-suggestions/${s.id}/ignore`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <X className="size-4" aria-hidden="true" /> Ignore
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <div role="status" aria-live="polite" className="empty:hidden">
                    {busy && (
                        <p className="flex items-center gap-2 text-sm font-semibold">
                            <Loader2 className="size-4 motion-safe:animate-spin" aria-hidden="true" /> {busy}
                        </p>
                    )}
                    {!busy && message && (
                        <p
                            className={`rounded-xl p-3 text-sm ${message.tone === 'ok' ? 'bg-tone-green-bg text-tone-green-fg' : 'bg-tone-red-bg text-tone-red-fg'}`}
                        >
                            {message.text}
                        </p>
                    )}
                </div>
            </div>
        </SectionCard>
    );
}
