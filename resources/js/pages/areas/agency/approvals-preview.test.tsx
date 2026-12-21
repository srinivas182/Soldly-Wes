import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ useForm: vi.fn(), usePage: () => ({ props: { flash: {} } }) }));

import { BuyerPreview } from './approvals';

describe('The buyer page in Approvals (Sprint 51.1)', () => {
    it('opens the exact buyer page in phone, tablet or desktop size', () => {
        render(<BuyerPreview url="/agency/listings/l1/preview?frame=1" address="9 Fig Tree Lane" />);
        expect(screen.queryByTitle(/Buyer page/)).toBeNull(); // nothing loads until asked

        fireEvent.click(screen.getByRole('button', { name: 'See the buyer page' }));
        const frame = screen.getByTitle('Buyer page for 9 Fig Tree Lane, desktop size');
        expect(frame).toHaveAttribute('src', '/agency/listings/l1/preview?frame=1');
        expect(frame).toHaveStyle({ width: '1280px' });

        fireEvent.click(screen.getByRole('radio', { name: 'Phone' }));
        expect(screen.getByTitle('Buyer page for 9 Fig Tree Lane, phone size')).toHaveStyle({ width: '390px' });
        expect(screen.getByRole('link', { name: 'Open full screen' })).toHaveAttribute('href', '/agency/listings/l1/preview');
    });
});
