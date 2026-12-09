import { act, fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { type MarketingAsset, MarketingPieces } from './marketing-pieces';

const asset = (kind: MarketingAsset['kind'], variant: string, label: string): MarketingAsset => ({
    kind,
    variant,
    label,
    url: `/m/${variant}`,
    size: 1000,
    generated_at: '2026-12-08 10:00:00',
});

describe('Marketing pieces', () => {
    it('lists the pieces by kind and makes them on request', async () => {
        globalThis.fetch = vi
            .fn()
            .mockResolvedValueOnce({ ok: true, json: async () => ({ assets: [] }) })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    assets: [
                        asset('brochure', 'classic', 'Brochure, Classic (A4 PDF)'),
                        asset('sign', '1200x900', 'Signboard artwork, 1200 × 900 mm (PDF with 3 mm bleed)'),
                        asset('social', 'square-just_listed', 'Just listed: square post (1080 × 1080)'),
                    ],
                }),
            });

        render(<MarketingPieces base="/seller/listings/l1" hasPhotos />);
        expect(globalThis.fetch).not.toHaveBeenCalled(); // nothing loads until it is opened
        await act(async () => {
            const details = screen.getByText('Brochures, cards, signboards and social images').closest('details') as HTMLDetailsElement;
            details.open = true;
            fireEvent(details, new Event('toggle'));
        });
        expect(vi.mocked(globalThis.fetch).mock.calls[0][0]).toBe('/seller/listings/l1/marketing');
        expect(screen.queryByText('Brochures')).not.toBeInTheDocument();

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: 'Make them now' }));
        });
        expect(vi.mocked(globalThis.fetch).mock.calls[1][0]).toBe('/seller/listings/l1/marketing');
        expect(screen.getByRole('link', { name: /Brochure, Classic/ })).toHaveAttribute('href', '/m/classic');
        expect(screen.getByText('Signboard artwork')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Just listed: square post/ })).toHaveAttribute('download');
        expect(screen.getByRole('button', { name: 'Update now' })).toBeInTheDocument();
    });

    it('asks for photos first', async () => {
        globalThis.fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ assets: [] }) });
        await act(async () => {
            render(<MarketingPieces base="/seller/listings/l1" hasPhotos={false} />);
        });
        expect(screen.getByText(/Add photos first/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Make them now' })).toBeDisabled();
    });
});
