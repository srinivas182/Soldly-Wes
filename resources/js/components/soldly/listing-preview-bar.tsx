/** Shown above a listing's buyer-view preview (Sprint 44.3): it isn't live, the search card, the checks, and sharing. */
import { useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Eye, Link2, Monitor, Smartphone, Tablet, X } from 'lucide-react';
import { useState } from 'react';

import { useLockBodyScroll } from '@/hooks/use-lock-body-scroll';

import { PropertyCard, type PropertyCardData } from '@/components/soldly/property-card';

export interface PreviewCheck {
    key: string;
    label: string;
    passed: boolean;
    detail: string | null;
}

export type ListingPreviewInfo =
    | {
          mode: 'studio';
          back: string;
          shareUrl: string;
          card: PropertyCardData;
          checks: PreviewCheck[];
          approval: { at: string; name: string | null } | null;
          vendorCanApprove: boolean;
          live: boolean;
      }
    | {
          /** Inside the phone or tablet view of the preview: the page alone, no bar (Sprint 51.4). */
          mode: 'frame';
          back: string;
      }
    | {
          mode: 'shared';
          card: PropertyCardData;
          canApprove: boolean;
          approved: { at: string; name: string | null } | null;
          approveUrl: string;
          expires: string;
      };

function csrf(): string {
    return decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

export function ListingPreviewBar({ preview }: { preview: ListingPreviewInfo }) {
    if (preview.mode === 'frame') return null;
    return (
        <section aria-label="Preview" className="border-b border-amber-200 bg-amber-50">
            <div className="mx-auto max-w-6xl space-y-4 px-4 py-4 sm:px-6">
                <p className="flex items-center gap-2 font-semibold text-amber-950">
                    <Eye className="size-5" aria-hidden="true" />
                    {preview.mode === 'studio' && preview.live
                        ? 'This is how buyers see this listing now.'
                        : 'Preview: this is how buyers will see the listing. It isn’t live yet, and buttons on this page don’t send anything.'}
                </p>
                {preview.mode === 'studio' ? <StudioPart preview={preview} /> : <SharedPart preview={preview} />}
            </div>
        </section>
    );
}

const DEVICES = [
    { key: 'phone', label: 'Phone', width: 390, height: 780, Icon: Smartphone },
    { key: 'tablet', label: 'Tablet', width: 820, height: 1000, Icon: Tablet },
] as const;

/** See the page as it looks on a phone or a tablet (Sprint 51.4); this window is the desktop view. */
export function DeviceViews() {
    const [device, setDevice] = useState<(typeof DEVICES)[number] | null>(null);
    useLockBodyScroll(device !== null); // Parul, 31 Dec: the page behind stays still while the preview is open (Sprint 71.8)
    const src = typeof window === 'undefined' ? '' : `${window.location.pathname}?frame=1`;
    return (
        <div className="flex flex-wrap items-center gap-2" role="group" aria-label="See it on">
            <span className="text-sm font-medium">See it on:</span>
            {DEVICES.map((d) => (
                <button
                    key={d.key}
                    type="button"
                    onClick={() => setDevice(d)}
                    className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-3 text-sm font-medium"
                >
                    <d.Icon className="size-4" aria-hidden="true" /> {d.label}
                </button>
            ))}
            <span className="text-brand-muted inline-flex items-center gap-1.5 text-sm">
                <Monitor className="size-4" aria-hidden="true" /> Desktop is this page
            </span>
            {device && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-label={`${device.label} view`}
                    className="fixed inset-0 z-[160] flex flex-col items-center overflow-auto overscroll-contain bg-black/70 p-4"
                >
                    <div className="mb-3 flex w-full max-w-[860px] items-center justify-between text-white">
                        <p className="font-semibold">
                            {device.label} view ({device.width} px wide)
                        </p>
                        <button
                            type="button"
                            onClick={() => setDevice(null)}
                            className="inline-flex size-11 items-center justify-center rounded-full hover:bg-white/10"
                            aria-label="Close"
                            autoFocus
                        >
                            <X className="size-6" aria-hidden="true" />
                        </button>
                    </div>
                    <iframe
                        src={src}
                        title={`The listing on a ${device.label.toLowerCase()}`}
                        style={{ width: device.width, height: device.height, maxWidth: '100%' }}
                        className="shrink-0 rounded-[28px] border-8 border-black bg-white"
                    />
                </div>
            )}
        </div>
    );
}

function StudioPart({ preview }: { preview: Extract<ListingPreviewInfo, { mode: 'studio' }> }) {
    const [link, setLink] = useState<{ url: string; expires: string; can_approve: boolean } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [copied, setCopied] = useState(false);
    const failing = preview.checks.filter((c) => !c.passed);

    const share = async () => {
        setError(null);
        try {
            const res = await fetch(preview.shareUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) throw new Error();
            setLink(await res.json());
        } catch {
            setError('The link couldn’t be made. Please try again.');
        }
    };

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,320px)_1fr]">
            <div>
                <p className="mb-2 text-sm font-medium">In search results and on portals</p>
                <div className="pointer-events-none">
                    <PropertyCard property={preview.card} />
                </div>
            </div>
            <div className="space-y-3 text-sm">
                <p className="font-medium">
                    {failing.length === 0
                        ? 'Everything checked looks good.'
                        : `${failing.length} thing${failing.length === 1 ? '' : 's'} to fix first`}
                </p>
                <ul className="space-y-1.5">
                    {preview.checks.map((c) => (
                        <li key={c.key} className="flex gap-2">
                            {c.passed ? (
                                <CheckCircle2 className="text-tone-green-fg mt-0.5 size-4 shrink-0" aria-label="Done" />
                            ) : (
                                <AlertTriangle className="text-tone-orange-fg mt-0.5 size-4 shrink-0" aria-label="To fix" />
                            )}
                            <span>
                                <span className="font-medium">{c.label}</span>
                                {c.detail ? `: ${c.detail}` : ''}
                                {!c.passed && (
                                    <>
                                        {' '}
                                        <a className="underline" href={preview.back}>
                                            Fix
                                        </a>
                                    </>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
                {preview.approval && (
                    <p className="text-tone-green-fg">
                        Approved by {preview.approval.name ?? 'the vendor'} on {preview.approval.at}.
                    </p>
                )}
                <DeviceViews />
                <div className="flex flex-wrap items-center gap-2">
                    <a href={preview.back} className="bg-brand-ink inline-flex min-h-10 items-center rounded-full px-4 font-semibold text-white">
                        Back to editing
                    </a>
                    <button
                        type="button"
                        onClick={() => void share()}
                        className="border-brand-line inline-flex min-h-10 items-center gap-1.5 rounded-full border bg-white px-4 font-medium"
                    >
                        <Link2 className="size-4" aria-hidden="true" />{' '}
                        {preview.vendorCanApprove ? 'Send to the vendor to approve' : 'Share a private preview'}
                    </button>
                </div>
                {link && (
                    <div className="rounded-lg bg-white p-3">
                        <p className="break-all">{link.url}</p>
                        <p className="text-brand-muted mt-1">
                            Private and not shown on search engines. Works until {link.expires}.
                            {link.can_approve ? ' The vendor can approve it from this link.' : ''}
                        </p>
                        <button
                            type="button"
                            className="mt-2 underline"
                            onClick={() => {
                                void navigator.clipboard?.writeText(link.url);
                                setCopied(true);
                            }}
                        >
                            {copied ? 'Copied' : 'Copy link'}
                        </button>
                    </div>
                )}
                {error && <p role="alert">{error}</p>}
            </div>
        </div>
    );
}

function SharedPart({ preview }: { preview: Extract<ListingPreviewInfo, { mode: 'shared' }> }) {
    const form = useForm<{ name: string; confirm: boolean }>({ name: '', confirm: false });

    if (preview.approved) {
        return (
            <p className="text-tone-green-fg text-sm">
                Approved by {preview.approved.name ?? 'the vendor'} on {preview.approved.at}. Thank you.
            </p>
        );
    }
    if (!preview.canApprove) {
        return <p className="text-sm">This private preview works until {preview.expires}.</p>;
    }

    return (
        <form
            className="flex flex-wrap items-end gap-3 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(preview.approveUrl, { preserveScroll: true });
            }}
        >
            <label className="block">
                <span className="mb-1 block font-medium">Your name</span>
                <input
                    className="border-brand-line rounded-lg border bg-white px-3 py-2"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    required
                    maxLength={120}
                />
            </label>
            <label className="flex items-center gap-2">
                <input type="checkbox" checked={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.checked)} />
                I’ve checked the listing and approve it
            </label>
            <button type="submit" disabled={form.processing} className="bg-brand-ink min-h-10 rounded-full px-4 font-semibold text-white">
                Approve the listing
            </button>
            {(form.errors.name || form.errors.confirm) && (
                <p role="alert" className="w-full text-red-700">
                    {form.errors.name ?? form.errors.confirm}
                </p>
            )}
        </form>
    );
}
