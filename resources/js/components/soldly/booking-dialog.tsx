import { router } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';
import { type ReactNode, useState } from 'react';

import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';

/** The booking token in a link like /inspection-bookings/{token}, or null for any other link. */
export function bookingToken(url: string): string | null {
    const m = /\/inspection-bookings\/([A-Za-z0-9]{40})$/.exec(url);
    return m ? m[1] : null;
}

/**
 * Sprint 71.8 (Akshay, 31 Dec): an inspection booking opens in a pop-up on the buyer's own page (add to calendar,
 * cancel) instead of a separate bare page. The link still works without JavaScript and from emails and texts.
 */
export function BookingLink({
    url,
    title,
    detail,
    upcoming = true,
    className,
    children,
}: {
    url: string;
    title: string;
    detail?: string | null;
    upcoming?: boolean;
    className?: string;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const [busy, setBusy] = useState(false);
    const token = bookingToken(url);
    if (token === null) {
        return (
            <a href={url} className={className}>
                {children}
            </a>
        );
    }

    const cancel = () => {
        setBusy(true);
        router.post(
            `/inspection-bookings/${token}/cancel`,
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setBusy(false);
                    setOpen(false);
                    setConfirm(false);
                },
            },
        );
    };

    return (
        <>
            <a
                href={url}
                className={className}
                onClick={(e) => {
                    e.preventDefault();
                    setOpen(true);
                }}
            >
                {children}
            </a>
            <Dialog
                open={open}
                onOpenChange={(o) => {
                    setOpen(o);
                    if (!o) setConfirm(false);
                }}
            >
                <DialogContent>
                    <DialogTitle>Your inspection</DialogTitle>
                    <DialogDescription className="text-brand-ink text-base">
                        {title}
                        {detail ? <span className="text-brand-muted mt-1 block text-sm">{detail}</span> : null}
                    </DialogDescription>
                    {upcoming ? (
                        confirm ? (
                            <div className="mt-2">
                                <p className="font-medium">Cancel this booking? Your place goes to someone else.</p>
                                <div className="mt-3 flex flex-wrap gap-3">
                                    <button
                                        type="button"
                                        disabled={busy}
                                        onClick={cancel}
                                        className="bg-tone-red-fg inline-flex min-h-11 items-center rounded-full px-5 font-semibold text-white disabled:opacity-60"
                                    >
                                        Yes, cancel my booking
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setConfirm(false)}
                                        className="border-brand-line min-h-11 rounded-full border bg-white px-5 font-semibold"
                                    >
                                        Keep it
                                    </button>
                                </div>
                            </div>
                        ) : (
                            <div className="mt-2 flex flex-wrap gap-3">
                                <a
                                    href={`/inspection-bookings/${token}.ics`}
                                    className="bg-brand-ink inline-flex min-h-11 items-center gap-2 rounded-full px-5 font-semibold text-white"
                                >
                                    <CalendarPlus className="size-4" aria-hidden="true" /> Add to calendar
                                </a>
                                <button
                                    type="button"
                                    onClick={() => setConfirm(true)}
                                    className="border-brand-line min-h-11 rounded-full border bg-white px-5 font-semibold"
                                >
                                    Cancel my booking
                                </button>
                            </div>
                        )
                    ) : null}
                </DialogContent>
            </Dialog>
        </>
    );
}
