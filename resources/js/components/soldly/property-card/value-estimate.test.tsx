import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const router = vi.hoisted(() => ({ reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router }));

import { ValueEstimate } from './value-estimate';

afterEach(() => {
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

describe('What is it worth today? (Sprint 76.2)', () => {
    it('needs the condition, then shows the range and why, marked as an estimate', async () => {
        const fetchMock = vi.fn(async () => ({
            ok: true,
            json: async () => ({ thing: { value: { low: 350, high: 500, reason: 'A 4-year-old dishwasher in good condition.', at: '2 Jan 2027' } } }),
        }));
        vi.stubGlobal('fetch', fetchMock);
        render(<ValueEstimate base="/seller/property-card/x" thingId={5} condition={null} value={null} photo={null} />);
        const go = screen.getByRole('button', { name: /Estimate its value/ });
        expect(go).toBeDisabled();
        fireEvent.change(screen.getByRole('combobox'), { target: { value: 'Good' } });
        fireEvent.change(screen.getByLabelText('Photo of the appliance'), { target: { files: [new File(['x'], 'dw.jpg', { type: 'image/jpeg' })] } });
        expect(screen.getByRole('button', { name: /Photo added/ })).toBeInTheDocument();
        fireEvent.click(go);

        expect(await screen.findByText('About $350 to $500')).toBeInTheDocument();
        expect(screen.getByText('A 4-year-old dishwasher in good condition.')).toBeInTheDocument();
        expect(screen.getByText(/An AI estimate of its second-hand value on 2 Jan 2027, not a valuation/)).toBeInTheDocument();
        const [url, init] = fetchMock.mock.calls[0] as unknown as [string, RequestInit];
        expect(url).toBe('/seller/property-card/x/things/5/value');
        expect((init.body as FormData).get('condition')).toBe('Good');
        expect(router.reload).toHaveBeenCalled();
    });

    it('says why when it cannot estimate', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => ({ ok: false, json: async () => ({ errors: { value: ["Estimating a value isn't available right now."] } }) })),
        );
        render(<ValueEstimate base="/b" thingId={5} condition="Fair" value={null} photo={null} />);
        fireEvent.click(screen.getByRole('button', { name: /Estimate its value/ }));
        expect(await screen.findByText(/isn't available right now/)).toBeInTheDocument();
    });
});
