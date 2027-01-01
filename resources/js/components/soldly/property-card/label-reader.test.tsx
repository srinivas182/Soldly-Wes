import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { barPixels, LabelReader } from './label-reader';

describe('Read the label (Sprint 72.4)', () => {
    it('keeps the black bar inside the picture', () => {
        expect(barPixels({ x: 0.1, y: 0.72, w: 0.8, h: 0.1 }, 1000, 500)).toEqual({ x: 100, y: 360, w: 800, h: 50 });
        expect(barPixels({ x: 0.9, y: 0.99, w: 0.5, h: 0.2 }, 1000, 500)).toEqual({ x: 500, y: 400, w: 500, h: 100 });
    });

    it('says AI never sees the serial number, and lets the owner type it instead', () => {
        const onResult = vi.fn();
        render(<LabelReader open base="/seller/property-card/x" onClose={() => {}} onResult={onResult} />);
        expect(screen.getByText(/AI never sees your serial number/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Photo of the label' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'I’ll type it' }));
        expect(onResult).toHaveBeenCalledWith({ name: null, brand: null, model: null, power: null, dropped: false });
    });
});
