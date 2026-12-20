import { router } from '@inertiajs/react';
import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

import { type AgencyOffice, AgencyOffices } from './agency-offices';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
    Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
    router: { post: vi.fn(), delete: vi.fn() },
    usePage: () => ({ props: { flash: { status: 'Office added. It is your head office.' } } }),
    useForm: (initial: Record<string, unknown>) => {
        const [data, setAll] = useState(initial);
        return { data, errors: {}, processing: false, setData: (k: string, v: unknown) => setAll((d) => ({ ...d, [k]: v })), post, put: vi.fn() };
    },
}));

const head: AgencyOffice = {
    id: 1,
    name: 'Head office',
    street_address: '112 Moorabool Street',
    suburb: { id: 6, label: 'Geelong VIC 3220' },
    phone: '03 5222 1234',
    email: null,
    is_head_office: true,
    members: 2,
    listings: 1,
};

describe('Offices (Sprint 48.23)', () => {
    it('opens the head office form when there are no offices yet', () => {
        render(<AgencyOffices offices={[]} limit={3} canEdit />);
        expect(screen.getByRole('form', { name: 'New office' })).toBeInTheDocument();
        expect(screen.getByLabelText('Office name')).toHaveValue('Head office');
        expect(screen.getByText('Your first office is your head office. You can change this later.')).toBeInTheDocument();
        expect(screen.getByText(/Your plan includes 3 offices\./)).toBeInTheDocument();
    });

    it('lists offices with the head office badge and what uses them', () => {
        render(
            <AgencyOffices
                offices={[
                    head,
                    { ...head, id: 2, name: 'Ocean Grove', street_address: '64 The Terrace', is_head_office: false, members: 0, listings: 0 },
                ]}
                limit={3}
                canEdit
            />,
        );
        expect(screen.getByRole('status')).toHaveTextContent('Office added. It is your head office.');
        expect(screen.getByText('112 Moorabool Street, Geelong VIC 3220')).toBeInTheDocument();
        expect(screen.getByText(/2 team members · 1 listing/)).toBeInTheDocument();
        expect(screen.getAllByText('Head office', { selector: 'span' })).toHaveLength(1);
        // The head office can't be removed while there are others; the other office can become head office.
        expect(screen.queryByRole('button', { name: 'Remove Head office' })).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Make Ocean Grove the head office' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Remove Ocean Grove' }));
        expect(screen.getByText(/Its own brand kit, if it has one, is removed\./)).toBeInTheDocument();
    });

    it('asks before moving the head office (QA round 4)', () => {
        render(
            <AgencyOffices
                offices={[
                    head,
                    { ...head, id: 2, name: 'Ocean Grove', street_address: '64 The Terrace', is_head_office: false, members: 0, listings: 0 },
                ]}
                limit={3}
                canEdit
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Make Ocean Grove the head office' }));
        expect(router.post).not.toHaveBeenCalled();
        expect(screen.getByText(/Make Ocean Grove the head office\? Its address is used on your tax invoices/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
        expect(router.post).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Make Ocean Grove the head office' }));
        fireEvent.click(screen.getByRole('button', { name: 'Yes, make it the head office' }));
        expect(router.post).toHaveBeenCalledWith('/agency/offices/2/head', {}, expect.objectContaining({ preserveScroll: true }));
    });

    it('points to Billing when the plan has no more offices', () => {
        render(<AgencyOffices offices={[head]} limit={1} canEdit />);
        expect(screen.queryByRole('button', { name: 'Add an office' })).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Billing' })).toHaveAttribute('href', '/agency/billing');
    });

    it('shows nothing to change to people without settings access', () => {
        render(<AgencyOffices offices={[head]} limit={null} canEdit={false} />);
        expect(screen.queryByRole('button', { name: /Change|Remove|Add an office/ })).not.toBeInTheDocument();
        expect(screen.getByText(/as many offices as you need/)).toBeInTheDocument();
    });
});
