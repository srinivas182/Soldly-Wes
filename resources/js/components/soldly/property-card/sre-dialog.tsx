import { router } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { useEffect, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

export interface SreState {
    status: 'sending' | 'sent' | 'failed' | null;
    problem: 'closed' | 'refused' | null;
    link: string | null;
    ends: string | null;
    sent_photos: number | null;
    photos: number;
    max: number;
    agreement: string;
}

/**
 * Sprint 72.9: "Keep my card on SRE too". The owner reads what goes and what does not, says yes in the agreed words,
 * and sees the link only after every photo is in. SRE off or down: a kind message, and the card here is safe.
 */
export function SreDialog({ open, onClose, base, sre }: { open: boolean; onClose: () => void; base: string; sre: SreState }) {
    const [agree, setAgree] = useState(false);
    const [error, setError] = useState<string | null>(null);

    // While it sends, look again every few seconds.
    useEffect(() => {
        if (sre.status !== 'sending') return;
        const t = window.setInterval(() => router.reload({ only: ['sre'] }), 3000);
        return () => window.clearInterval(t);
    }, [sre.status]);

    const send = () =>
        router.post(
            `${base}/sre`,
            { agree },
            { preserveScroll: true, onError: (e) => setError(e.agree ?? 'Something went wrong. Please try again.') },
        );

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Keep my card on SRE too</DialogTitle>
                    <DialogDescription>
                        A copy on Social Real Estate, which you open there with your own sign-in. Your card here stays as it is.
                    </DialogDescription>
                </DialogHeader>

                {sre.status === 'sending' && (
                    <p role="status" className="bg-brand-mint rounded-xl p-4 text-sm">
                        Sending your card and {sre.photos} {sre.photos === 1 ? 'photo' : 'photos'}. The link shows here when the last photo is in.
                    </p>
                )}

                {sre.status === 'sent' && sre.link && (
                    <div className="bg-brand-mint rounded-xl p-4 text-sm">
                        <p className="font-bold">Your card is on Social Real Estate, with {sre.sent_photos ?? 0} photos.</p>
                        <p className="mt-1">Open it and sign in or join with the same email. The link works until {sre.ends}.</p>
                        <Button asChild className="bg-brand-green hover:bg-brand-green-dark mt-3 rounded-full text-white">
                            <a href={sre.link} target="_blank" rel="noopener noreferrer">
                                Open it on Social Real Estate
                            </a>
                        </Button>
                    </div>
                )}

                {sre.status === 'failed' && (
                    <p role="alert" className="rounded-xl bg-[#fff1e8] p-4 text-sm">
                        {sre.problem === 'refused'
                            ? "Social Real Estate couldn't take your card as it is. Your card here is safe, and we're looking at it."
                            : "Social Real Estate isn't taking cards right now. Your card here is safe. Please try again later."}
                    </p>
                )}

                {sre.status !== 'sending' && (
                    <>
                        <div className="grid gap-3 text-sm sm:grid-cols-2">
                            <div>
                                <b className="mb-1 block">What goes</b>
                                <ul className="grid gap-1">
                                    {[
                                        'The address and the home',
                                        'Every room, its size and surfaces, your own lines and notes',
                                        `Photos (${Math.min(sre.photos, sre.max)}, ${sre.max} at most)`,
                                        'Appliances with prices and serial numbers',
                                    ].map((t) => (
                                        <li key={t} className="flex gap-2">
                                            <Check className="text-brand-green mt-0.5 size-4 shrink-0" aria-hidden /> {t}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                            <div>
                                <b className="mb-1 block">What is not sent</b>
                                <ul className="grid gap-1">
                                    {['Receipts', 'Photos of labels', "What a helper added that you haven't kept"].map((t) => (
                                        <li key={t} className="flex gap-2">
                                            <X className="text-brand-orange mt-0.5 size-4 shrink-0" aria-hidden /> {t}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </div>
                        <label className="bg-brand-mint flex items-start gap-3 rounded-xl p-3 text-sm">
                            <input
                                type="checkbox"
                                className="accent-brand-green mt-0.5 size-4"
                                checked={agree}
                                onChange={(e) => setAgree(e.target.checked)}
                            />
                            <span>{sre.agreement}</span>
                        </label>
                        {error && <p className="text-brand-orange text-sm">{error}</p>}
                        <Button onClick={send} disabled={!agree} className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                            {sre.status === 'sent' ? 'Send it again (a new link)' : 'Send my card'}
                        </Button>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
