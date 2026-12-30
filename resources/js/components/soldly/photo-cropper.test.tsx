import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const sizes: Record<string, { width: number; height: number }> = {
    'tiny.jpg': { width: 640, height: 480 },
    'portrait.jpg': { width: 1200, height: 1600 },
    'good.jpg': { width: 2400, height: 1800 },
};
vi.mock('@/components/soldly/photo-cropper', async (orig) => {
    const real = await orig<typeof import('./photo-cropper')>();
    return { ...real, imageSize: async (f: File) => ({ ...sizes[f.name], url: 'blob:x' }) };
});

import { MediaManager } from './media-manager';
import { asJpeg, fullFrame, judgePhoto, KEPT_TYPES } from './photo-cropper';

describe('Photo checks before upload (Sprint 51.3)', () => {
    it('judges photos as the server does', () => {
        expect(judgePhoto(640, 480).kind).toBe('too_small');
        expect(judgePhoto(1200, 1600).kind).toBe('crop'); // portrait
        expect(judgePhoto(3840, 2160).kind).toBe('crop'); // 16:9
        expect(judgePhoto(2400, 1800).kind).toBe('ok');
        expect(fullFrame(3840, 2160)).toEqual({ x: 480, y: 0, w: 2880, h: 2160 });
        expect(fullFrame(1200, 1600)).toEqual({ x: 0, y: 350, w: 1200, h: 900 });
    });

    describe('in the uploader', () => {
        const calls: string[] = [];
        beforeEach(() => {
            calls.length = 0;
            globalThis.fetch = vi.fn(async (_url: string, init?: RequestInit) => {
                const body = init?.body;
                if (body instanceof FormData) calls.push((body.get('file') as File).name);
                return { status: 200, ok: true, json: async () => ({ media: [], listing: {} }) };
            }) as unknown as typeof fetch;
            URL.revokeObjectURL = vi.fn();
        });

        const mount = () =>
            render(
                <MediaManager
                    base="/agency/listings/l1"
                    media={[]}
                    limits={{ max_photos: 40, max_floor_plans: 3, max_documents: 10, max_upload_kb: 20480 }}
                    docKinds={{}}
                    state="NSW"
                    disabled={false}
                    onChange={() => undefined}
                />,
            );
        const pick = (...names: string[]) =>
            act(async () => {
                fireEvent.change(screen.getByLabelText('Choose photos to upload'), {
                    target: { files: names.map((n) => new File(['x'], n, { type: 'image/jpeg' })) },
                });
            });

        it('refuses a photo that is too small, with the reason, and uploads the rest', async () => {
            mount();
            await pick('tiny.jpg', 'good.jpg');
            await waitFor(() => expect(calls).toEqual(['good.jpg']));
            expect(screen.getByRole('alert')).toHaveTextContent('tiny.jpg is too small (640 × 480)');
        });

        it('opens the crop tool for a portrait photo; keep it, or leave it out', async () => {
            mount();
            await pick('portrait.jpg');
            expect(await screen.findByRole('dialog', { name: 'Crop portrait.jpg to 4:3' })).toHaveTextContent('can’t be the cover');
            await act(async () => fireEvent.click(screen.getByRole('button', { name: 'Keep as it is' })));
            await waitFor(() => expect(calls).toEqual(['portrait.jpg']));

            await pick('portrait.jpg');
            await act(async () => fireEvent.click(await screen.findByRole('button', { name: 'Don’t add this photo' })));
            await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
            expect(calls).toEqual(['portrait.jpg']);
        });
    });
});

describe('Photo types (Sprint 70.10)', () => {
    it('keeps JPEG, PNG and WebP as they are', async () => {
        const file = new File(['x'], 'front.png', { type: 'image/png' });
        expect(await asJpeg(file, 'blob:x', 1600, 1200)).toBe(file);
        expect(KEPT_TYPES).not.toContain('image/avif');
    });
});
