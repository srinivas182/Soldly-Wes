import { ReelDownloads, ReelSettings, type ReelChoices, type ReelOptions, type ReelShape } from '@/components/soldly/reel-settings';
import { SocialCaptions } from '@/components/soldly/social-captions';
import { Download, FileText, Image as ImageIcon } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface MarketingAsset {
    kind: 'brochure' | 'window_card' | 'sign' | 'postcard' | 'dl_flyer' | 'social';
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
    { kind: 'window_card', title: 'Window cards', help: 'For the office window. Print-ready PDFs with 3 mm bleed and crop marks.' },
    { kind: 'sign', title: 'Signboard artwork', help: 'Print-ready PDFs with 3 mm bleed. Send them to your sign printer.' },
    {
        kind: 'postcard',
        title: 'Letterbox postcards',
        help: 'Two-sided A6 postcards for the street. Just sold cards link neighbours to your price estimate.',
    },
    { kind: 'dl_flyer', title: 'DL flyers', help: 'Two-sided 99 × 210 mm flyers for letterbox drops.' },
    { kind: 'social', title: 'Social images', help: 'Post them on Facebook, Instagram or anywhere else; link to the listing page.' },
];

/** The listing's video reel (Sprint 16.4), in every shape with the owner's choices (Sprint 46.2). */
export interface OwnerReel extends Partial<ReelOptions> {
    shapes?: ReelShape[];
    settings?: ReelChoices;
    status: 'none' | 'pending' | 'ready' | 'failed';
    poster: string | null;
    video: string | null;
    download: string | null;
    seconds: number | null;
    made_at: string | null;
    due: boolean;
    error: string | null;
}

/** A kind of piece this listing can use its own template for (agency listings, Sprint 12.2). */
export interface ListingTemplate {
    kind: string;
    label: string;
    current: number;
    own: number | null;
    options: { id: number; name: string }[];
}

/** Brochures, window cards, signboard artwork, letterbox pieces and social images for a listing, made from its details. */
export function MarketingPieces({ base, hasPhotos }: { base: string; hasPhotos: boolean }) {
    const [assets, setAssets] = useState<MarketingAsset[] | null>(null);
    const [templates, setTemplates] = useState<ListingTemplate[] | null>(null);
    const [share, setShare] = useState<{ url: string; text: string } | null>(null);
    const [reel, setReel] = useState<OwnerReel | null>(null);
    const [reelBusy, setReelBusy] = useState(false);
    const [copied, setCopied] = useState(false);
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
            .then((json) => {
                setAssets(json.assets as MarketingAsset[]);
                setTemplates((json.templates as ListingTemplate[] | null | undefined) ?? null);
                setShare((json.share as { url: string; text: string } | null | undefined) ?? null);
                setReel((json.reel as OwnerReel | null | undefined) ?? null);
            })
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

    const makeReel = async () => {
        setReelBusy(true);
        setError(null);
        try {
            const response = await fetch(`${base}/marketing/reel`, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': csrf() },
            });
            const json = await response.json();
            if (!response.ok) {
                throw new Error(json.message ?? 'Something went wrong. Please try again.');
            }
            setReel(json.reel as OwnerReel);
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Something went wrong.');
        } finally {
            setReelBusy(false);
        }
    };

    const chooseTemplate = async (kind: string, templateId: number | null) => {
        setError(null);
        try {
            const response = await fetch(`${base}/marketing/templates`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ kind, template_id: templateId }),
            });
            const json = await response.json();
            if (!response.ok) {
                throw new Error(json.errors?.template?.[0] ?? json.message ?? 'Something went wrong. Please try again.');
            }
            setTemplates(json.templates as ListingTemplate[]);
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Something went wrong.');
        }
    };

    return (
        <details
            id="marketing"
            open={open}
            onToggle={(e) => setOpen((e.target as HTMLDetailsElement).open)}
            className="border-brand-line mb-5 rounded-2xl border bg-white px-5 py-4"
        >
            <summary className="cursor-pointer font-semibold">Brochures, cards, signboards and social images</summary>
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
            {reel && (
                <div className="border-brand-line mt-4 rounded-xl border p-4">
                    <h3 className="font-semibold">Video reel</h3>
                    <p className="text-brand-muted mt-1 text-sm">
                        A video in three shapes (vertical, square and landscape) for Instagram, TikTok, Facebook and YouTube, made from your photos
                        with the key facts as captions. No music unless you choose it. It updates itself when the photos or price change.
                    </p>
                    {reel.status === 'ready' && reel.video ? (
                        <div className="mt-3 flex flex-wrap items-start gap-4">
                            <video
                                src={reel.video}
                                poster={reel.poster ?? undefined}
                                controls
                                muted
                                playsInline
                                preload="none"
                                className="aspect-[9/16] w-36 rounded-lg bg-black"
                                aria-label="Your listing reel"
                            />
                            <div className="space-y-2 text-sm">
                                {reel.seconds !== null && <p>{Math.round(reel.seconds)} seconds</p>}
                                {reel.shapes ? (
                                    <ReelDownloads shapes={reel.shapes} />
                                ) : (
                                    reel.download && (
                                        <a
                                            href={reel.download}
                                            className="bg-brand-ink inline-flex min-h-10 items-center gap-2 rounded-full px-4 font-medium text-white"
                                        >
                                            <Download className="size-4" aria-hidden="true" /> Download the reel
                                        </a>
                                    )
                                )}
                                {reel.due && <p className="text-brand-muted">Your listing has changed, so a new reel is on its way.</p>}
                            </div>
                        </div>
                    ) : (
                        <p className="mt-2 text-sm" role="status">
                            {reel.status === 'failed'
                                ? (reel.error ?? 'We couldn’t make the reel just now.')
                                : 'Your reel is being made. It takes a few minutes.'}
                        </p>
                    )}
                    {reel.due && reel.status !== 'pending' && (
                        <button
                            type="button"
                            disabled={reelBusy}
                            onClick={() => void makeReel()}
                            className="border-brand-line mt-3 inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-medium disabled:opacity-40"
                        >
                            {reelBusy ? 'Starting…' : reel.status === 'ready' ? 'Update the reel now' : 'Make the reel now'}
                        </button>
                    )}
                    {reel.settings && reel.photos && reel.lengths && (
                        <ReelSettings<OwnerReel>
                            base={base}
                            choices={reel.settings}
                            options={{
                                photos: reel.photos,
                                lengths: reel.lengths,
                                tracks: reel.tracks ?? [],
                                qr_available: reel.qr_available ?? false,
                            }}
                            onSaved={setReel}
                        />
                    )}
                </div>
            )}
            {hasPhotos && <SocialCaptions base={base} video={reel?.shapes?.find((x) => x.shape === 'square')?.download ?? reel?.download ?? null} />}
            {share && (
                <div className="border-brand-line mt-4 rounded-xl border p-3">
                    <h3 className="text-sm font-semibold">Share your listing</h3>
                    <p className="mt-1 text-sm">{share.text}</p>
                    <div className="mt-2 flex flex-wrap gap-2 text-sm">
                        <a
                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 font-medium"
                            href={`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(share.url)}`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            Facebook<span className="sr-only"> (opens in a new tab)</span>
                        </a>
                        <a
                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 font-medium"
                            href={`https://wa.me/?text=${encodeURIComponent(`${share.text} ${share.url}`)}`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            WhatsApp<span className="sr-only"> (opens in a new tab)</span>
                        </a>
                        <a
                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 font-medium"
                            href={`mailto:?subject=${encodeURIComponent(share.text)}&body=${encodeURIComponent(share.url)}`}
                        >
                            Email
                        </a>
                        <button
                            type="button"
                            className="border-brand-line inline-flex min-h-11 items-center rounded-full border px-4 font-medium"
                            onClick={() => {
                                void navigator.clipboard?.writeText(`${share.text} ${share.url}`).then(() => setCopied(true));
                            }}
                        >
                            Copy words and link
                        </button>
                    </div>
                    <p role="status" className="text-brand-muted mt-1 text-xs">
                        {copied ? 'Copied.' : 'Use the social images and the DL flyer below with it.'}
                    </p>
                </div>
            )}
            {templates && templates.length > 0 && (
                <fieldset className="border-brand-line mt-4 rounded-xl border p-3">
                    <legend className="px-1 text-sm font-semibold">Templates for this listing</legend>
                    <div className="grid gap-3 sm:grid-cols-2">
                        {templates.map((t) => (
                            <label key={t.kind} className="block text-sm">
                                {t.label}
                                <select
                                    className="border-brand-line mt-1 block w-full rounded-xl border bg-white px-3 py-2"
                                    value={t.own ?? ''}
                                    onChange={(e) => void chooseTemplate(t.kind, e.target.value === '' ? null : Number(e.target.value))}
                                >
                                    <option value="">
                                        Agency's choice{t.own === null ? ` (${t.options.find((o) => o.id === t.current)?.name ?? 'default'})` : ''}
                                    </option>
                                    {t.options.map((o) => (
                                        <option key={o.id} value={o.id}>
                                            {o.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        ))}
                    </div>
                    <p className="text-brand-muted mt-2 text-xs">
                        A change remakes this listing's pieces in a moment. Choose "Update now" to see them.
                    </p>
                </fieldset>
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
