import { Download, FileText, Image as ImageIcon } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface MarketingAsset {
    kind: 'brochure' | 'sign' | 'social';
    variant: string;
    label: string;
    url: string;
    size: number;
    generated_at: string;
}

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

const groups: { kind: MarketingAsset['kind']; title: string; help: string }[] = [
    { kind: 'brochure', title: 'Brochures', help: 'A4, ready to print or email. The first is your storefront’s usual layout.' },
    { kind: 'sign', title: 'Signboard artwork', help: 'Print-ready PDFs with 3 mm bleed. Send them to your sign printer.' },
    { kind: 'social', title: 'Social images', help: 'Post them on Facebook, Instagram or anywhere else; link to the listing page.' },
];

/** Brochures, signboard artwork and social images for a listing, made from its details. */
export function MarketingPieces({ base, hasPhotos }: { base: string; hasPhotos: boolean }) {
    const [assets, setAssets] = useState<MarketingAsset[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    // Loaded when opened, so editing the listing never waits on it.
    const [open, setOpen] = useState(() => typeof window !== 'undefined' && window.location.hash === '#marketing');

    useEffect(() => {
        if (!open || assets !== null) {
            return;
        }
        fetch(`${base}/marketing`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => (r.ok ? r.json() : { assets: [] }))
            .then((json) => setAssets(json.assets as MarketingAsset[]))
            .catch(() => setAssets([]));
    }, [base, open, assets]);

    const make = async () => {
        setBusy(true);
        setError(null);
        try {
            const response = await fetch(`${base}/marketing`, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': csrf() },
            });
            const json = await response.json();
            if (!response.ok) {
                throw new Error(json.errors?.marketing?.[0] ?? json.message ?? 'Something went wrong. Please try again.');
            }
            setAssets(json.assets as MarketingAsset[]);
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Something went wrong.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <details
            id="marketing"
            open={open}
            onToggle={(e) => setOpen((e.target as HTMLDetailsElement).open)}
            className="border-brand-line mb-5 rounded-2xl border bg-white px-5 py-4"
        >
            <summary className="cursor-pointer font-semibold">Brochure, sign and social images</summary>
            <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                <button
                    type="button"
                    disabled={busy || !hasPhotos}
                    onClick={() => void make()}
                    className="border-brand-line inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-medium disabled:opacity-40"
                >
                    {busy ? 'Making…' : assets && assets.length > 0 ? 'Update now' : 'Make them now'}
                </button>
            </div>
            <p className="text-brand-muted mt-1 text-sm">
                {hasPhotos
                    ? 'Made in your storefront’s brand from the listing, and updated automatically when a live listing changes.'
                    : 'Add photos first, then your marketing pieces can be made.'}
            </p>
            {error && (
                <p role="alert" className="text-tone-red-fg mt-2 text-sm">
                    {error}
                </p>
            )}
            {assets === null ? (
                <p className="text-brand-muted mt-3 text-sm">{open ? 'Loading…' : ''}</p>
            ) : (
                groups.map((group) => {
                    const items = assets.filter((a) => a.kind === group.kind);
                    if (items.length === 0) {
                        return null;
                    }
                    return (
                        <div key={group.kind} className="mt-4">
                            <h3 className="text-sm font-semibold">{group.title}</h3>
                            <p className="text-brand-muted text-xs">{group.help}</p>
                            <ul className={group.kind === 'social' ? 'mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4' : 'mt-2 space-y-1.5'}>
                                {items.map((asset) => (
                                    <li key={asset.variant}>
                                        <a href={asset.url} download className="inline-flex items-start gap-1.5 text-sm underline">
                                            {group.kind === 'social' ? (
                                                <span className="block">
                                                    <img
                                                        src={asset.url}
                                                        alt=""
                                                        className="border-brand-line mb-1 max-h-32 rounded border object-contain"
                                                    />
                                                    <span className="inline-flex items-center gap-1">
                                                        <ImageIcon className="size-3.5" aria-hidden="true" /> {asset.label}
                                                    </span>
                                                </span>
                                            ) : (
                                                <>
                                                    <FileText className="mt-0.5 size-4 shrink-0" aria-hidden="true" /> {asset.label}
                                                    <Download className="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                                                </>
                                            )}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    );
                })
            )}
        </details>
    );
}
