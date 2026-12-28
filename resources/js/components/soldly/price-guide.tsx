import { Download, FileText, X } from 'lucide-react';
import { useState } from 'react';

import * as DialogPrimitive from '@radix-ui/react-dialog';

import { Dialog, DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from '@/components/ui/dialog';

/**
 * The agent's price guide on a listing (Sprint 67.1, Wes): a link beside the price that opens the PDF on the
 * page, with a button to download it.
 */
export function PriceGuide({ guide, address }: { guide: { url: string; label: string }; address: string }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold underline underline-offset-4"
            >
                <FileText className="size-4" aria-hidden="true" />
                {guide.label}
                <span className="text-brand-muted font-normal no-underline">(PDF)</span>
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogPortal>
                    <DialogOverlay />
                    <DialogPrimitive.Content className="bg-background fixed top-1/2 left-1/2 z-50 flex h-[90vh] w-[calc(100vw-1.5rem)] max-w-5xl -translate-x-1/2 -translate-y-1/2 flex-col gap-3 rounded-xl p-3 shadow-lg sm:p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <DialogTitle className="text-base">{guide.label}</DialogTitle>
                                <DialogDescription className="text-brand-muted text-sm">{address}</DialogDescription>
                            </div>
                            <div className="flex items-center gap-2">
                                <a
                                    href={`${guide.url}?download=1`}
                                    download
                                    className="bg-brand-ink inline-flex min-h-11 items-center gap-1.5 rounded-full px-4 text-sm font-semibold text-white"
                                >
                                    <Download className="size-4" aria-hidden="true" /> Download
                                </a>
                                <DialogClose className="border-brand-line inline-flex min-h-11 items-center gap-1.5 rounded-full border px-4 text-sm font-semibold">
                                    <X className="size-4" aria-hidden="true" /> Close
                                </DialogClose>
                            </div>
                        </div>
                        <object
                            data={guide.url}
                            type="application/pdf"
                            className="border-brand-line min-h-0 w-full flex-1 rounded-lg border"
                            aria-label={guide.label}
                        >
                            <p className="p-4 text-sm">
                                Your browser can’t show the PDF here.{' '}
                                <a href={guide.url} target="_blank" rel="noreferrer" className="underline">
                                    Open it in a new tab
                                </a>{' '}
                                or download it.
                            </p>
                        </object>
                    </DialogPrimitive.Content>
                </DialogPortal>
            </Dialog>
        </>
    );
}
