import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
const routerPost = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        router: { post: (...a: unknown[]) => routerPost(...a) },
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

    it('asks where the agency is coming from and goes straight to bringing its data (Sprint 34.4)', () => {
        const moving = {
            answered: false,
            source: null,
            sources: [
                { key: 'rex', label: 'Rex', api: true },
                { key: 'mantis', label: 'MantisProperty', api: false },
            ],
        };
        render(<Setup agency={agency} storefront={null} subscription={null} states={['QLD']} canEdit checklist={checklist} moving={moving} />);
        fireEvent.click(screen.getByRole('button', { name: 'MantisProperty' }));
        expect(screen.queryByRole('button', { name: /API key/ })).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Rex' }));
        fireEvent.click(screen.getByRole('button', { name: 'Bring your data' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/setup/move', { source: 'rex', next: 'import' });
        expect(screen.getByRole('button', { name: 'I have an API key for Rex' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Not moving from another system' }));
        expect(routerPost).toHaveBeenLastCalledWith('/agency/setup/move', { source: null, next: 'skip' });
    });
});
