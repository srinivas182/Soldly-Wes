/**
 * Photo checks before upload, and the crop tool (Sprint 51.3, owner 21 Dec 2026: "add image with right dimension, if
 * not, alert before listing, taking and showing fix").
 *
 * - Under 800 × 600 (the portals' minimum): refused before it is sent, with the reason.
 * - Not 4:3, or portrait: the crop tool opens, framed at 4:3, to crop it or keep it as it is.
 * The same rules as the server's checks (ImageProcessor), so nothing is a surprise after upload.
 */
import { type KeyboardEvent, type PointerEvent, useEffect, useRef, useState } from 'react';

import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';

export const PORTAL_MIN = [800, 600] as const;
const RATIO = 4 / 3;

export type PhotoVerdict = { kind: 'ok' } | { kind: 'too_small'; message: string } | { kind: 'crop'; reason: string };

/** What to do with a photo of this size, before it is uploaded. */
export function judgePhoto(width: number, height: number): PhotoVerdict {
    const long = Math.max(width, height);
    const short = Math.min(width, height);
    if (long < PORTAL_MIN[0] || short < PORTAL_MIN[1]) {
        return {
            kind: 'too_small',
            message: `is too small (${width} × ${height}). realestate.com.au and Domain need at least 800 × 600. Use the original photo from your phone or camera.`,
        };
    }
    if (height > width)
        return { kind: 'crop', reason: 'This photo is portrait. Landscape photos fill the gallery; a portrait photo can’t be the cover.' };
    if (Math.abs(width / height - RATIO) > 0.04)
        return { kind: 'crop', reason: 'The portals show photos at 4:3, so the edges of this one would be cut off.' };
    return { kind: 'ok' };
}

/** The width and height of an image file, read in the browser. */
export async function imageSize(file: Blob): Promise<{ width: number; height: number; url: string }> {
    const url = URL.createObjectURL(file);
    const img = new Image();
    await new Promise<void>((resolve, reject) => {
        img.onload = () => resolve();
        img.onerror = () => reject(new Error('This file couldn’t be opened as a photo.'));
        img.src = url;
    });
    return { width: img.naturalWidth, height: img.naturalHeight, url };
}

/** Photo types the server keeps as they are; anything else the browser can open (AVIF, HEIC on Safari) is sent as JPEG. */
export const KEPT_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

/**
 * The whole photo as a JPEG (retest 30 Dec 2026, Sprint 70.10): "Keep as it is" on an AVIF photo used to be refused as
 * an unsupported type, while the cropped copy worked.
 */
export async function asJpeg(file: File, url: string, width: number, height: number): Promise<File> {
    if (KEPT_TYPES.includes(file.type)) return file;
    const img = new Image();
    img.src = url;
    await img.decode().catch(() => undefined);
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    canvas.getContext('2d')?.drawImage(img, 0, 0, width, height);
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92));

    return blob ? new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
}

/** The largest 4:3 frame that fits, centred. Sizes are in the photo's own pixels. */
export function fullFrame(width: number, height: number): { x: number; y: number; w: number; h: number } {
    const w = Math.min(width, Math.round(height * RATIO));
    const h = Math.round(w / RATIO);
    return { x: Math.round((width - w) / 2), y: Math.round((height - h) / 2), w, h };
}

export interface CropRequest {
    name: string;
    url: string;
    width: number;
    height: number;
    reason: string;
}

/**
 * Crop a photo to 4:3: drag the frame (or use the arrow keys), and set its size. "Keep as it is" uploads the photo
 * unchanged.
 */
export function PhotoCropper({
    request,
    onCrop,
    onKeep,
    onSkip,
}: {
    request: CropRequest;
    onCrop: (blob: Blob) => void;
    onKeep: () => void;
    onSkip: () => void;
}) {
    const max = fullFrame(request.width, request.height);
    const [size, setSize] = useState(100);
    const [frame, setFrame] = useState(max);
    const box = useRef<HTMLDivElement>(null);
    const drag = useRef<{ x: number; y: number; fx: number; fy: number } | null>(null);
    const [shown, setShown] = useState(1); // displayed pixels per photo pixel

    // Resize around the frame's centre, keeping it inside the photo.
    useEffect(() => {
        setFrame((f) => {
            const w = Math.max(Math.round((max.w * size) / 100), Math.min(max.w, PORTAL_MIN[0]));
            const h = Math.round(w / RATIO);
            const cx = f.x + f.w / 2;
            const cy = f.y + f.h / 2;
            return clamp({ x: Math.round(cx - w / 2), y: Math.round(cy - h / 2), w, h }, request.width, request.height);
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [size]);

    const measure = (el: HTMLImageElement | null) => {
        if (el && el.clientWidth > 0) setShown(el.clientWidth / request.width);
    };
    const move = (dx: number, dy: number) => setFrame((f) => clamp({ ...f, x: f.x + dx, y: f.y + dy }, request.width, request.height));
    const onDown = (e: PointerEvent) => {
        (e.target as HTMLElement).setPointerCapture?.(e.pointerId);
        drag.current = { x: e.clientX, y: e.clientY, fx: frame.x, fy: frame.y };
    };
    const onMove = (e: PointerEvent) => {
        const d = drag.current;
        if (!d) return;
        setFrame((f) =>
            clamp(
                { ...f, x: Math.round(d.fx + (e.clientX - d.x) / shown), y: Math.round(d.fy + (e.clientY - d.y) / shown) },
                request.width,
                request.height,
            ),
        );
    };
    const onKey = (e: KeyboardEvent) => {
        const step = Math.round(20 / Math.max(shown, 0.05));
        const moves: Record<string, [number, number]> = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
        if (moves[e.key]) {
            e.preventDefault();
            move(...moves[e.key]);
        }
    };

    const crop = async () => {
        const img = new Image();
        img.src = request.url;
        await img.decode().catch(() => undefined);
        const canvas = document.createElement('canvas');
        canvas.width = frame.w;
        canvas.height = frame.h;
        canvas.getContext('2d')?.drawImage(img, frame.x, frame.y, frame.w, frame.h, 0, 0, frame.w, frame.h);
        canvas.toBlob((blob) => blob && onCrop(blob), 'image/jpeg', 0.92);
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onSkip()}>
            <DialogContent className="max-w-3xl">
                <DialogTitle>Crop {request.name} to 4:3</DialogTitle>
                <DialogDescription>{request.reason} Drag the frame to choose what shows, or keep the photo as it is.</DialogDescription>
                <div
                    ref={box}
                    className="relative mx-auto mt-2 max-h-[60vh] w-fit overflow-hidden rounded-lg select-none"
                    onPointerMove={onMove}
                    onPointerUp={() => (drag.current = null)}
                >
                    <img
                        ref={measure}
                        src={request.url}
                        alt=""
                        className="block max-h-[60vh] max-w-full"
                        draggable={false}
                        onLoad={(e) => measure(e.currentTarget)}
                    />
                    <div
                        role="slider"
                        tabIndex={0}
                        aria-label="Crop frame: drag, or use the arrow keys to move it"
                        aria-valuetext={`${frame.w} × ${frame.h} pixels from ${frame.x}, ${frame.y}`}
                        aria-valuenow={frame.x}
                        onPointerDown={onDown}
                        onKeyDown={onKey}
                        className="focus-visible:ring-brand-green absolute cursor-move border-2 border-white outline-none focus-visible:ring-4"
                        style={{
                            left: frame.x * shown,
                            top: frame.y * shown,
                            width: frame.w * shown,
                            height: frame.h * shown,
                            boxShadow: '0 0 0 9999px rgba(0,0,0,0.55)',
                        }}
                    >
                        <span className="absolute inset-x-1/3 inset-y-0 border-x border-white/50" aria-hidden="true" />
                        <span className="absolute inset-x-0 inset-y-1/3 border-y border-white/50" aria-hidden="true" />
                    </div>
                </div>
                <label className="mt-3 flex items-center gap-3 text-sm font-medium">
                    Size
                    <input type="range" min={40} max={100} value={size} onChange={(e) => setSize(Number(e.target.value))} className="flex-1" />
                    <span className="text-brand-muted w-28 text-right">
                        {frame.w} × {frame.h}
                    </span>
                </label>
                <div className="mt-4 flex flex-wrap justify-end gap-2">
                    <button type="button" onClick={onSkip} className="min-h-11 rounded-full px-4 text-sm font-semibold underline">
                        Don’t add this photo
                    </button>
                    <button
                        type="button"
                        onClick={onKeep}
                        className="border-brand-line min-h-11 rounded-full border bg-white px-5 text-sm font-semibold"
                    >
                        Keep as it is
                    </button>
                    <button
                        type="button"
                        onClick={() => void crop()}
                        className="bg-brand-ink min-h-11 rounded-full px-5 text-sm font-semibold text-white"
                    >
                        Crop to 4:3
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

function clamp(f: { x: number; y: number; w: number; h: number }, width: number, height: number) {
    return { ...f, x: Math.min(Math.max(0, f.x), width - f.w), y: Math.min(Math.max(0, f.y), height - f.h) };
}
