import { Link, router } from '@inertiajs/react';
import { CalendarPlus, Check, ExternalLink, QrCode, Share2, X } from 'lucide-react';
import { useState } from 'react';

import { PortalChip, type PortalRow } from '@/components/soldly/portal-status';

export interface LiveNoticeData {
    address: string;
    photo: string | null;
    url: string;
    live_since: string;
    portals: Pick<PortalRow, 'name' | 'status' | 'label' | 'ad_url'>[];
    open_home_url: string;
    sign_url: string;
}

/**
 * "Your listing is live" (Sprint 71.4): full width, the first time the seller comes back after approval.
 * Where the home is live, with a link as each portal confirms, and the next three things to do.
 */
export function ListingLive({ id, live }: { id: string; live: LiveNoticeData }) {
    const [shared, setShared] = useState<string | null>(null);

    const share = async () => {
        try {
            if (typeof navigator.share === 'function') {
                await navigator.share({ title: live.address, url: live.url });
                return;
            }
            await navigator.clipboard.writeText(live.url);
            setShared('Link copied. Paste it into a message or a post.');
        } catch {
            setShared(`Copy this link to share it: ${live.url}`);
        }
    };

    return (
        <section aria-labelledby={`live-${id}`} className="bg-brand-mint border-brand-green/30 relative mb-5 overflow-hidden rounded-2xl border">
            <button
                type="button"
                onClick={() => router.post(`/seller/listings/${id}/live-seen`, {}, { preserveScroll: true })}
                className="hover:bg-brand-green/10 absolute top-3 right-3 inline-flex size-11 items-center justify-center rounded-full"
                aria-label={`Close the message that ${live.address} is live`}
            >
                <X className="size-5" aria-hidden="true" />
            </button>
            <div className="grid gap-5 p-5 sm:p-6 md:grid-cols-[minmax(0,16rem)_1fr]">
                {live.photo ? (
                    <img src={live.photo} alt={`Front photo of ${live.address}`} className="aspect-[4/3] w-full rounded-xl object-cover" />
                ) : null}
                <div className="min-w-0">
                    <div className="flex items-center gap-3">
                        <span className="bg-brand-green inline-flex size-14 shrink-0 items-center justify-center rounded-full text-white">
                            <Check className="size-8" strokeWidth={3} aria-hidden="true" />
                        </span>
                        <div className="pr-10">
                            <h2 id={`live-${id}`} className="text-2xl font-bold sm:text-3xl">
                                Your listing is live
                            </h2>
                            <p className="text-brand-muted">{live.address}</p>
                        </div>
                    </div>

                    <h3 className="mt-5 text-sm font-semibold">Where buyers can see it</h3>
                    <ul className="mt-2 flex flex-wrap gap-2 text-sm">
                        <li>
                            <a
                                href={live.url}
                                target="_blank"
                                rel="noreferrer"
                                className="text-brand-green inline-flex items-center gap-1 font-medium underline"
                            >
                                Your listing page <ExternalLink className="size-3.5" aria-hidden="true" />
                                <span className="sr-only">(opens in a new tab)</span>
                            </a>
                        </li>
                        {live.portals.map((p) => (
                            <li key={p.name}>
                                {p.ad_url ? (
                                    <a href={p.ad_url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1">
                                        <PortalChip portal={{ key: p.name, ...p }} />
                                        <span className="sr-only">(opens {p.name} in a new tab)</span>
                                    </a>
                                ) : (
                                    <PortalChip portal={{ key: p.name, ...p }} />
                                )}
                            </li>
                        ))}
                    </ul>
                    {live.portals.some((p) => p.status !== 'live') && (
                        <p className="text-brand-muted mt-1 text-xs">Each portal gets a link here once it shows your home, usually within a day.</p>
                    )}

                    <h3 className="mt-5 text-sm font-semibold">Next three things to do</h3>
                    <ul className="mt-2 grid gap-2 sm:grid-cols-3">
                        <li>
                            <button
                                type="button"
                                onClick={share}
                                className="bg-brand-ink inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full px-4 text-sm font-semibold text-white"
                            >
                                <Share2 className="size-4" aria-hidden="true" /> Share it
                            </button>
                        </li>
                        <li>
                            <Link
                                href={live.open_home_url}
                                className="border-brand-ink inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full border bg-white px-4 text-sm font-semibold"
                            >
                                <CalendarPlus className="size-4" aria-hidden="true" /> Set an open home
                            </Link>
                        </li>
                        <li>
                            <Link
                                href={live.sign_url}
                                className="border-brand-ink inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full border bg-white px-4 text-sm font-semibold"
                            >
                                <QrCode className="size-4" aria-hidden="true" /> Print the QR sign
                            </Link>
                        </li>
                    </ul>
                    <p role="status" className="mt-2 text-sm">
                        {shared}
                    </p>
                </div>
            </div>
        </section>
    );
}
