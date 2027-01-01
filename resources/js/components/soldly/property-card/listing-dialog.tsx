import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/**
 * Use it in my listing (Sprint 72.7): chosen photos, features, room sizes and what stays go into a draft listing.
 * Prices, serial numbers and notes never go.
 */
export function ListingDialog({
    open,
    onClose,
    base,
    drafts,
    photos,
    estimateUrl = '/estimate',
}: {
    open: boolean;
    onClose: () => void;
    base: string;
    drafts: { id: string; address: string }[];
    photos: { id: string; thumb: string }[];
    estimateUrl?: string;
}) {
    const [listing, setListing] = useState(drafts[0]?.id ?? '');
    const [chosen, setChosen] = useState<string[]>(photos.slice(0, 12).map((p) => p.id));
    const [parts, setParts] = useState({ features: true, sizes: true, stays: true });
    const [busy, setBusy] = useState(false);
    const send = () => {
        setBusy(true);
        router.post(
            `${base}/to-listing`,
            { listing, photos: chosen, ...parts },
            { preserveScroll: true, onSuccess: onClose, onFinish: () => setBusy(false) },
        );
    };
    const part = (key: keyof typeof parts, label: string, hint: string) => (
        <label className="flex items-start gap-3 text-sm">
            <input
                type="checkbox"
                checked={parts[key]}
                onChange={(e) => setParts({ ...parts, [key]: e.target.checked })}
                className="accent-brand-green mt-0.5 size-4"
            />
            <span>
                <b className="block">{label}</b>
                <span className="text-brand-muted">{hint}</span>
            </span>
        </label>
    );
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Use it in my listing</DialogTitle>
                    <DialogDescription>
                        It goes into a draft, so you can check it before you send it for approval. Prices, serial numbers and notes never go.
                    </DialogDescription>
                </DialogHeader>
                {drafts.length === 0 ? (
                    <div className="bg-brand-mint rounded-xl p-4 text-sm">
                        <p>You have no draft listing. Start one from the price estimate, then come back here.</p>
                        <Button asChild className="bg-brand-green hover:bg-brand-green-dark mt-3 rounded-full text-white">
                            <a href={estimateUrl}>Start a free listing</a>
                        </Button>
                    </div>
                ) : (
                    <>
                        {drafts.length > 1 && (
                            <label className="text-sm">
                                <span className="text-brand-muted mb-1 block text-xs font-semibold">Which draft?</span>
                                <select
                                    value={listing}
                                    onChange={(e) => setListing(e.target.value)}
                                    className="border-brand-line h-10 w-full rounded-lg border bg-white px-2"
                                >
                                    {drafts.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.address}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {drafts.length === 1 && (
                            <p className="text-sm">
                                Into your draft for <b>{drafts[0].address}</b>.
                            </p>
                        )}
                        {photos.length > 0 && (
                            <fieldset>
                                <legend className="mb-2 text-sm font-bold">
                                    Photos <span className="text-brand-muted font-normal">({chosen.length} chosen)</span>
                                </legend>
                                <div className="grid grid-cols-4 gap-2">
                                    {photos.map((p, i) => {
                                        const on = chosen.includes(p.id);
                                        return (
                                            <button
                                                key={p.id}
                                                type="button"
                                                aria-pressed={on}
                                                aria-label={`Photo ${i + 1}`}
                                                onClick={() => setChosen(on ? chosen.filter((x) => x !== p.id) : [...chosen, p.id])}
                                                className={`relative aspect-square overflow-hidden rounded-lg ${on ? 'ring-brand-green ring-2 ring-offset-1' : 'opacity-60'}`}
                                            >
                                                <img src={p.thumb} alt="" className="h-full w-full object-cover" />
                                                {on && (
                                                    <span className="bg-brand-green absolute top-1 right-1 grid size-5 place-items-center rounded-full text-white">
                                                        <Check className="size-3" />
                                                    </span>
                                                )}
                                            </button>
                                        );
                                    })}
                                </div>
                            </fieldset>
                        )}
                        <div className="space-y-3">
                            {part('features', 'Features', 'Ticked on your listing, such as dishwasher or deck.')}
                            {part('sizes', 'Room sizes', 'A line in the description, such as "Kitchen: 5.4 × 4.2 m, 22.7 m²".')}
                            {part('stays', 'What stays', 'Appliances that stay with the home, in the description.')}
                        </div>
                        <Button
                            onClick={send}
                            disabled={busy || listing === ''}
                            className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white"
                        >
                            Put it in my draft
                        </Button>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
