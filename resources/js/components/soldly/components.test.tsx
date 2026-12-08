import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { initials, InitialsAvatar } from './initials-avatar';
import { KpiTile } from './kpi-tile';
import { ProgressBar } from './progress-bar';
import { listingStatusTone, portalStatusTone, StatusBadge } from './status-badge';

describe('StatusBadge', () => {
    it('renders its label with the tone', () => {
        render(<StatusBadge tone="red">Rejected</StatusBadge>);
        expect(screen.getByText('Rejected')).toHaveAttribute('data-tone', 'red');
    });

    it('maps every listing and portal status to a tone', () => {
        expect(listingStatusTone.active).toBe('green');
        expect(listingStatusTone.draft).toBe('orange');
        expect(portalStatusTone.rejected).toBe('red');
        expect(portalStatusTone.live).toBe('green');
    });
});

describe('ProgressBar', () => {
    it('exposes its value to assistive technology and clamps it', () => {
        render(<ProgressBar value={140} label="Setup progress" />);
        const bar = screen.getByRole('progressbar', { name: 'Setup progress' });
        expect(bar).toHaveAttribute('aria-valuenow', '100');
    });
});

describe('KpiTile', () => {
    it('shows label, value and note', () => {
        render(<KpiTile label="Active listings" value={38} note="+6 this month" trend="up" />);
        expect(screen.getByText('Active listings')).toBeInTheDocument();
        expect(screen.getByText('38')).toBeInTheDocument();
        expect(screen.getByText('+6 this month')).toBeInTheDocument();
    });
});

describe('initials', () => {
    it('uses the first letters of the first two names', () => {
        expect(initials('Jess Morgan')).toBe('JM');
        expect(initials('kate de la Cruz')).toBe('KD');
        render(<InitialsAvatar name="Sam Reid" />);
        expect(screen.getByText('SR')).toBeInTheDocument();
    });
});
