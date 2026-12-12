import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        usePage: () => ({ url: '/agency/setup', props: { flash: { status: null }, errors: {} } }),
        useForm: <T,>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (k: keyof T, v: unknown) => setState((d) => ({ ...d, [k]: v })),
                put: vi.fn(),
                post: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import Setup from './setup';

const agency = {
    name: 'Northbank Property',
    legal_name: null,
    abn: null,
    abn_checked: false,
    abn_lookup: true,
    gst_registered: false,
    phone: '07 5555 0100',
    licence_number: 'DEMO-0001',
    licence_state: 'QLD',
    licence_verified: true,
};
const checklist = { name: 'agency_onboarding', steps: [], completed: 0, total: 0, percent: 100, nextStep: null };

describe('Set up your agency', () => {
    it('lets a principal add the ABN that goes on sellers’ tax invoices', () => {
        render(<Setup agency={agency} storefront={null} subscription={null} states={['QLD']} canEdit checklist={checklist} />);
        fireEvent.click(screen.getByRole('button', { name: 'Add your ABN' }));
        expect(screen.getByLabelText('ABN')).toBeInTheDocument();
        expect(screen.getByText(/We check the ABN with the Australian Business Register/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Save ABN' })).toBeInTheDocument();
    });

    it('does not offer it to people who cannot change settings', () => {
        render(<Setup agency={agency} storefront={null} subscription={null} states={['QLD']} canEdit={false} checklist={checklist} />);
        expect(screen.queryByRole('button', { name: 'Add your ABN' })).not.toBeInTheDocument();
    });
});
