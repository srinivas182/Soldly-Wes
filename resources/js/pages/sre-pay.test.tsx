import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { post: (...a: unknown[]) => post(...a) } }));

import SrePay from './sre-pay';

describe('SRE Pay now page (Sprint 48.2)', () => {
    it('lets the payer pay a waiting package, in SRE’s name', () => {
        render(<SrePay token="tok" status="failed" package="FlexSale" address="12 Harbour St" amount_cents={19900} done={false} />);
        expect(screen.getByText(/its name is on your card statement/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Pay now' }));
        expect(post).toHaveBeenCalledWith('/sre-payments/tok/pay');
    });

    it('says when it is paid or cancelled', () => {
        const { rerender } = render(<SrePay token="tok" status="paid" package="FlexSale" address={null} amount_cents={19900} done={false} />);
        expect(screen.getByRole('status')).toHaveTextContent('Paid, thank you');
        rerender(<SrePay token="tok" status="cancelled" package="FlexSale" address={null} amount_cents={19900} done={false} />);
        expect(screen.getByText(/cancelled because it wasn’t paid within 7 days/)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Pay now' })).not.toBeInTheDocument();
    });
});
