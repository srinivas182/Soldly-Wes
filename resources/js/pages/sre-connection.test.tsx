import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const del = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post: (...a: unknown[]) => post(...a), delete: (...a: unknown[]) => del(...a) },
    usePage: () => ({
        url: '/agency/connect-socialrealestate',
        props: {
            auth: { user: { name: 'Jess', email: 'jess@example.com' }, toolsOff: [] },
            currentAgency: null,
            name: 'SoldSolo',
            brand: { name: 'SoldSolo' },
            areas: [],
        },
    }),
}));

import SreConnection, { type SreConnectionRow, when } from './sre-connection';

const row: SreConnectionRow = {
    id: 7,
    type: 'agency',
    connection_id: 'grt_abc123',
    name: 'Harbour Realty',
    connected_by: 'Jess Principal',
    connected_at: '2026-12-20T02:00:00Z',
    last_read_at: new Date().toISOString(),
    full_sync_at: null,
    resync_requested_at: null,
    shared: 12,
    counts: { draft: 9, live: 3 },
    problem: null,
    can_change: true,
};

describe('socialrealestate.ai page (Sprint 63.2)', () => {
    it('shows the three steps, the connect button to SRE and the feed option when not connected', () => {
        render(
            <SreConnection
                area="agency"
                configured
                connectUrl="https://sre.test/crm/soldly/connect?who=agency&from=soldly"
                connections={[]}
                canManage
                feedsUrl="/agency/feeds"
                status={null}
            />,
        );

        expect(screen.getByText('Press Connect socialrealestate.ai')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Connect socialrealestate.ai/ })).toHaveAttribute(
            'href',
            'https://sre.test/crm/soldly/connect?who=agency&from=soldly',
        );
        expect(screen.getByRole('link', { name: 'Get your feed address' })).toHaveAttribute('href', '/agency/feeds');
        expect(screen.getByRole('link', { name: 'socialrealestate.ai' })).toHaveAttribute('aria-current', 'page');
    });

    it('shows connected with the facts, and resyncs or disconnects', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        render(<SreConnection area="agency" configured connectUrl="x" connections={[row]} canManage feedsUrl="/agency/feeds" status={null} />);

        expect(screen.getByText('Connected')).toBeInTheDocument();
        expect(screen.getByText('grt_abc123')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Copy' })).toBeInTheDocument();
        expect(screen.getByText(/Jess Principal/)).toBeInTheDocument();
        expect(screen.getByText('Drafts waiting for a package: 9, Live: 3')).toBeInTheDocument();
        expect(screen.queryByText('Press Connect socialrealestate.ai')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: /Send everything again/ }));
        expect(post).toHaveBeenCalledWith('/agency/connect-socialrealestate/7/resync', {}, expect.anything());
        fireEvent.click(screen.getByRole('button', { name: 'Disconnect' }));
        expect(del).toHaveBeenCalledWith('/agency/connect-socialrealestate/7', expect.anything());
    });

    it('tells an agent their agency already shares their listings', () => {
        render(<SreConnection area="agent" configured connectUrl="x" connections={[]} agencyConnected canManage feedsUrl={null} status={null} />);

        expect(screen.getByText('Your agency is connected')).toBeInTheDocument();
        expect(screen.queryByText('Press Connect socialrealestate.ai')).toBeNull();
    });

    it('shows a problem plainly and says nothing is lost', () => {
        render(
            <SreConnection
                area="agency"
                configured
                connectUrl="x"
                connections={[
                    {
                        ...row,
                        problem: {
                            at: null,
                            message:
                                'socialrealestate.ai didn’t accept our last update (The partner answered 503.). It will be sent again; nothing is lost.',
                        },
                    },
                ]}
                canManage
                feedsUrl={null}
                status={null}
            />,
        );
        expect(screen.getByRole('alert')).toHaveTextContent('nothing is lost');
    });

    it('reads times plainly', () => {
        const now = new Date('2026-12-24T12:00:00');
        expect(when(null, now)).toBe('Not yet');
        expect(when(new Date('2026-12-24T09:05:00').toISOString(), now)).toMatch(/^Today, /);
        expect(when(new Date('2026-12-23T09:05:00').toISOString(), now)).toMatch(/^Yesterday, /);
    });
});
