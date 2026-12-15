import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ router: { delete: vi.fn() }, usePage: () => ({ props: { name: 'SoldSolo' } }) }));

import { SrePanel, type SrePanelData } from './sre-panel';

const base: SrePanelData = {
    configured: true,
    connected: false,
    member: false,
    account: null,
    summary: null,
    quota: null,
    agency_percent: 20,
    seller_percent: 15,
};

describe('SrePanel', () => {
    it('invites agencies to connect or join with their saving', () => {
        render(<SrePanel sre={base} area="agency" />);
        expect(screen.getByText(/20% off your SoldSolo subscription/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Connect my account' })).toHaveAttribute('href', '/agency/socialrealestate/connect');
        expect(screen.getByRole('link', { name: 'Join socialrealestate.ai' })).toHaveAttribute('href', '/agency/socialrealestate/join');
    });

    it('shows a member their plan, quota and seller saving', () => {
        render(
            <SrePanel
                sre={{ ...base, connected: true, member: true, account: 'Kate on SRE', summary: 'Seller Plus member', quota: { used: 1, limit: 3 } }}
                area="seller"
            />,
        );
        expect(screen.getByText(/Seller Plus member/)).toBeInTheDocument();
        expect(screen.getByText(/1 of 3 listings used/)).toBeInTheDocument();
        expect(screen.getByText(/15% off SoldSolo packages/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Disconnect' })).toBeInTheDocument();
    });

    it('asks connected non-members to choose a paid plan', () => {
        render(<SrePanel sre={{ ...base, connected: true, summary: 'Free (free; members are on a paid plan)' }} area="agency" />);
        expect(screen.getByRole('link', { name: 'Choose a plan' })).toHaveAttribute('href', '/agency/socialrealestate/join');
    });
});
