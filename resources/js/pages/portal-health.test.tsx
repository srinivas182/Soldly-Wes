import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/link-tabs', () => ({ IntegrationTabs: () => null }));

import PortalHealth from './portal-health';

describe('Portal health (Sprint 31.5)', () => {
    it('shows each portal and refused listings with a fix link', () => {
        render(
            <PortalHealth
                area="agency"
                portals={[
                    { key: 'rea', name: 'realestate.com.au', live: 3, waiting: 2, refused: 1, stuck: 1, last_good_at: null, health: 'attention' },
                ]}
                refused={[
                    {
                        listing: '4 Pine Lane, Manly',
                        portal: 'realestate.com.au',
                        reason: 'Photos are too small.',
                        fix_url: '/agency/listings/x/edit',
                        at: null,
                    },
                ]}
            />,
        );
        expect(screen.getByLabelText('Needs attention')).toBeInTheDocument();
        expect(screen.getByText('(1 waiting over 6 hours)')).toBeInTheDocument();
        expect(screen.getByText('Photos are too small.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Fix it' })).toHaveAttribute('href', '/agency/listings/x/edit');
    });
});
