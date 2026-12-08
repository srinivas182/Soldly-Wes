import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { PortalStatusPanel } from './portal-status';

describe('Portal status', () => {
    it('shows each portal, lists a shared problem once and links to the fix', () => {
        const onFix = vi.fn();
        const price = { key: 'price', message: 'Add a price, or choose to hide it.', fix: 'price', blocks: true };
        render(
            <PortalStatusPanel
                onFix={onFix}
                portals={[
                    { key: 'rea', name: 'realestate.com.au', status: 'rejected', label: 'Needs a fix', ad_url: null, problems: [price] },
                    {
                        key: 'domain',
                        name: 'Domain',
                        status: 'rejected',
                        label: 'Needs a fix',
                        ad_url: null,
                        problems: [price, { key: 'portal_error', message: 'Domain said: Suburb not recognised', fix: null, blocks: true }],
                    },
                    { key: 'homely', name: 'Homely', status: 'live', label: 'Live', ad_url: 'https://www.homely.com.au/x', problems: [] },
                ]}
            />,
        );

        expect(screen.getByRole('list', { name: 'Status on each portal' })).toHaveTextContent('Homely: Live');
        expect(screen.getByRole('link', { name: 'See the ad on Homely (opens in a new tab)' })).toHaveAttribute(
            'href',
            'https://www.homely.com.au/x',
        );
        expect(screen.getAllByText('Add a price, or choose to hide it.')).toHaveLength(1);
        expect(screen.getByText('For realestate.com.au, Domain')).toBeInTheDocument();
        expect(screen.getByText('Domain said: Suburb not recognised')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Fix it' }));
        expect(onFix).toHaveBeenCalledWith('price');
    });
});
