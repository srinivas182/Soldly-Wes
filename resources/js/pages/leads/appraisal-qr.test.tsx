import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { flash: {}, auth: { user: { name: 'Wes' } } } }),
    useForm: () => ({ data: { label: '' }, setData: vi.fn(), post: vi.fn(), reset: vi.fn(), processing: false, errors: {} }),
    router: { delete: vi.fn() },
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import AppraisalQrPage from './appraisal-qr';

describe('Appraisal QR page', () => {
    it('shows each QR with its results and downloads', () => {
        render(
            <AppraisalQrPage
                area="agent"
                owner="Wes Agent"
                codes={[{ id: 3, label: 'Sold sign 12 Ocean Pde', url: 'https://northbank.test/q/abcdefgh', scans: 12, requests: 3, won: 1 }]}
            />,
        );
        expect(screen.getByText('Sold sign 12 Ocean Pde')).toBeInTheDocument();
        expect(screen.getByText('12')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Print card/ })).toHaveAttribute('href', '/agent/appraisal-qr/3/download/pdf');
        expect(screen.getByRole('img', { name: 'QR code for Sold sign 12 Ocean Pde' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Remove' })).toBeNull();
    });
});
