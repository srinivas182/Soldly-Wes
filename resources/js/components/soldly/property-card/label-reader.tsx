import { Camera, Lock } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { csrf } from '@/lib/post-json';

/** Where the black bar sits, as parts of the picture (0 to 1). */
export interface Bar {
    x: number;
    y: number;
    w: number;
    h: number;
}

export interface LabelResult {
    name: string | null;
    brand: string | null;
    model: string | null;
    power: string | null;
    dropped: boolean;
}

/** The bar in pixels of a picture of this size, never outside it. */
export function barPixels(bar: Bar, width: number, height: number): { x: number; y: number; w: number; h: number } {
    const w = Math.round(Math.min(1, Math.max(0.05, bar.w)) * width);
    const h = Math.round(Math.min(1, Math.max(0.03, bar.h)) * height);
    const x = Math.round(Math.min(1 - w / width, Math.max(0, bar.x)) * width);
    const y = Math.round(Math.min(1 - h / height, Math.max(0, bar.y)) * height);
    return { x, y, w, h };
}

/** The picture with the bar burned in, on this device: this is the only picture that leaves it. */
export async function coveredJpeg(img: HTMLImageElement, bar: Bar): Promise<Blob> {
    const scale = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight));
    const width = Math.max(1, Math.round(img.naturalWidth * scale));
    const height = Math.max(1, Math.round(img.naturalHeight * scale));
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx) throw new Error('This browser can’t cover the picture. Type it in instead.');
    ctx.drawImage(img, 0, 0, width, height);
    const r = barPixels(bar, width, height);
    ctx.fillStyle = '#000000';
    ctx.fillRect(r.x, r.y, r.w, r.h);
    return await new Promise<Blob>((resolve, reject) =>
        canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Try another photo.'))), 'image/jpeg', 0.9),
    );
}

/**
 * Read the label (Sprint 72.4): a photo of the label, a black bar dragged over the serial number, one press.
 * AI never sees the serial number; the picture is not kept.
 */
export function LabelReader({
    open,
    base,
    onClose,
    onResult,
}: {
    open: boolean;
    base: string;
    onClose: () => void;
    onResult: (r: LabelResult) => void;
}) {
    const [src, setSrc] = useState<string | null>(null);
    const [bar, setBar] = useState<Bar>({ x: 0.1, y: 0.72, w: 0.8, h: 0.1 });
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const file = useRef<HTMLInputElement>(null);
    const img = useRef<HTMLImageElement>(null);
    const drag = useRef<{ dx: number; dy: number } | null>(null);
    const frame = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) {
            setSrc((s) => {
                if (s) URL.revokeObjectURL(s);
                return null;
            });
            setError(null);
        }
    }, [open]);

    const pick = (f: File | undefined) => {
        if (!f) return;
        setError(null);
        setSrc(URL.createObjectURL(f));
    };
    const move = (clientX: number, clientY: number) => {
        const box = frame.current?.getBoundingClientRect();
        if (!box || !drag.current) return;
        const x = (clientX - box.left) / box.width - drag.current.dx;
        const y = (clientY - box.top) / box.height - drag.current.dy;
        setBar((b) => ({ ...b, x: Math.min(1 - b.w, Math.max(0, x)), y: Math.min(1 - b.h, Math.max(0, y)) }));
    };
    const grow = (f: number) =>
        setBar((b) => ({
            ...b,
            w: Math.min(1, Math.max(0.1, b.w * f)),
            h: Math.min(0.5, Math.max(0.04, b.h * f)),
            x: Math.max(0, Math.min(b.x, 1 - Math.min(1, b.w * f))),
        }));
    const read = async () => {
        if (!img.current) return;
        setBusy(true);
        setError(null);
        try {
            const blob = await coveredJpeg(img.current, bar);
            const body = new FormData();
            body.append('label', blob, 'label.jpg');
            const res = await fetch(`${base}/label`, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = (await res.json().catch(() => ({}))) as LabelResult & { message?: string };
            if (!res.ok) throw new Error(data.message ?? 'Something went wrong. Try again, or type it in.');
            onResult(data);
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Something went wrong.');
        } finally {
            setBusy(false);
        }
    };
    const px = src ? { left: `${bar.x * 100}%`, top: `${bar.y * 100}%`, width: `${bar.w * 100}%`, height: `${bar.h * 100}%` } : {};

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Read the label</DialogTitle>
                    <DialogDescription>
                        {src
                            ? 'Drag the black bar over the serial number.'
                            : 'Take a photo of the label with the brand and model. It is usually inside the door or at the back.'}
                    </DialogDescription>
                </DialogHeader>
                {!src ? (
                    <Button onClick={() => file.current?.click()} className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                        <Camera /> Photo of the label
                    </Button>
                ) : (
                    <>
                        <div
                            ref={frame}
                            className="relative touch-none overflow-hidden rounded-xl select-none"
                            onPointerMove={(e) => move(e.clientX, e.clientY)}
                            onPointerUp={() => (drag.current = null)}
                            onPointerLeave={() => (drag.current = null)}
                        >
                            <img ref={img} src={src} alt="The label" className="block w-full" draggable={false} />
                            <div
                                role="slider"
                                tabIndex={0}
                                aria-label="Black bar over the serial number. Use the arrow keys to move it."
                                aria-valuenow={Math.round(bar.y * 100)}
                                className="outline-brand-gold absolute flex cursor-move items-center justify-center rounded bg-black text-[11px] font-semibold text-white outline-2 outline-offset-2 outline-dashed"
                                style={px}
                                onPointerDown={(e) => {
                                    const box = frame.current?.getBoundingClientRect();
                                    if (!box) return;
                                    drag.current = { dx: (e.clientX - box.left) / box.width - bar.x, dy: (e.clientY - box.top) / box.height - bar.y };
                                    (e.target as HTMLElement).setPointerCapture?.(e.pointerId);
                                }}
                                onKeyDown={(e) => {
                                    const step = 0.02;
                                    const d = { ArrowUp: [0, -step], ArrowDown: [0, step], ArrowLeft: [-step, 0], ArrowRight: [step, 0] }[e.key];
                                    if (!d) return;
                                    e.preventDefault();
                                    setBar((b) => ({
                                        ...b,
                                        x: Math.min(1 - b.w, Math.max(0, b.x + d[0])),
                                        y: Math.min(1 - b.h, Math.max(0, b.y + d[1])),
                                    }));
                                }}
                            >
                                Hidden · drag to move
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                            <Button variant="outline" className="rounded-full" onClick={() => grow(0.8)}>
                                − Smaller bar
                            </Button>
                            <Button variant="outline" className="rounded-full" onClick={() => grow(1.25)}>
                                + Bigger bar
                            </Button>
                        </div>
                        <Button onClick={read} disabled={busy} className="bg-brand-green hover:bg-brand-green-dark rounded-full text-white">
                            {busy ? 'Reading…' : 'It’s covered. Read the label'}
                        </Button>
                    </>
                )}
                {error && (
                    <p className="text-brand-orange text-sm" role="alert">
                        {error}
                    </p>
                )}
                <div className="flex justify-between text-sm font-semibold">
                    {src ? (
                        <button type="button" className="text-brand-green" onClick={() => file.current?.click()}>
                            Another photo
                        </button>
                    ) : (
                        <span />
                    )}
                    <button
                        type="button"
                        className="text-brand-green"
                        onClick={() => onResult({ name: null, brand: null, model: null, power: null, dropped: false })}
                    >
                        I’ll type it
                    </button>
                </div>
                <p className="bg-brand-mint text-brand-green-dark flex gap-2 rounded-xl p-3 text-xs leading-relaxed">
                    <Lock className="mt-0.5 size-3.5 shrink-0" aria-hidden /> AI never sees your serial number. The bar is added on your device, only
                    the covered picture goes to AI, and it isn’t kept. Free.
                </p>
                <input
                    ref={file}
                    type="file"
                    accept="image/*"
                    capture="environment"
                    className="sr-only"
                    aria-label="Photo of the label"
                    onChange={(e) => pick(e.target.files?.[0])}
                />
            </DialogContent>
        </Dialog>
    );
}
