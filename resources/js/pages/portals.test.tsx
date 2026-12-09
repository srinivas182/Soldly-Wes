import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const put = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: vi.fn() },
        usePage: () => ({
            url: '/agency/portals',
            props: {
                auth: { user: { name: 'Pat', email: 'pat@example.com' } },
                currentAgency: { id: 1, name: 'Harbour Realty', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (key: keyof T, value: unknown) => setState((d) => ({ ...d, [key]: value })),
                put: (...a: unknown[]) => put(...a, data),
                post: vi.fn(),
                reset: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

import Portals, { type PortalConnection } from './portals';

const portal = (over: Partial<PortalConnection>): PortalConnection => ({
    key: 'rea',
    name: 'realestate.com.au',
    website: 'https://www.realestate.com.au',
    group: 'main',
    group_label: 'Main portals',
    ready: true,
    connector: 'rea',
    states: null,
    connected: false,
    portal_agency_id: null,
    default: true,
    delivery: 'feed',
    ftp: { host: '', username: '', directory: '', has_password: false },
    feed_url: null,
    last_synced_at: null,
    last_error: null,
    live: 0,
    needs_fix: 0,
    waiting: 0,
    ...over,
});

describe('Portals page', () => {
    it('connects a portal and shows the directory by group', () => {
        render(
            <Portals
                area="agency"
                agency="Harbour Realty"
                groups={{ main: 'Main portals', auction: 'Online auctions' }}
                portals={[
                    portal({}),
                    portal({
                        key: 'homely',
                        name: 'Homely',
                        connector: 'reaxml',
                        connected: true,
                        portal_agency_id: 'H-1',
                        live: 4,
                        needs_fix: 1,
                        feed_url: 'https://soldly.test/feeds/reaxml/abc.xml',
                    }),
                    portal({
                        key: 'openn',
                        name: 'Openn',
                        group: 'auction',
                        group_label: 'Online auctions',
                        ready: false,
                        connector: 'reaxml',
                        default: false,
                    }),
                ]}
            />,
        );

        expect(screen.getByText('4 live · 0 waiting · 1 need a fix')).toBeInTheDocument();
        expect(screen.getByText('https://soldly.test/feeds/reaxml/abc.xml')).toBeInTheDocument();
        expect(screen.getByText('Not confirmed by the portal yet')).toBeInTheDocument();
        expect(screen.getByText('Online auctions')).toBeInTheDocument();

        fireEvent.change(screen.getAllByLabelText('Your realestate.com.au agency ID')[0], { target: { value: 'HARB01' } });
        fireEvent.click(screen.getAllByRole('button', { name: 'Save' })[0]);
        expect(put).toHaveBeenCalledWith(
            '/agency/portals/rea',
            { preserveScroll: true },
            expect.objectContaining({ portal_agency_id: 'HARB01', default: true }),
        );

        fireEvent.click(screen.getAllByLabelText('We upload them by FTP')[0]);
        expect(screen.getAllByLabelText('FTP server').length).toBeGreaterThan(0);
    });

    it('asks for Juwai FTP details and saves them as an FTP upload', () => {
        put.mockClear();
        render(
            <Portals
                area="agency"
                agency="Harbour Realty"
                groups={{ overseas: 'Overseas buyers' }}
                portals={[
                    portal({ key: 'juwai', name: 'Juwai (buyers in China)', group: 'overseas', group_label: 'Overseas buyers', connector: 'juwai' }),
                ]}
            />,
        );

        expect(screen.getByText('Your Juwai FTP details')).toBeInTheDocument();
        expect(screen.queryByLabelText('We upload them by FTP')).not.toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('FTP server'), { target: { value: 'ftp.juwai.com' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save' }));
        expect(put).toHaveBeenCalledWith(
            '/agency/portals/juwai',
            { preserveScroll: true },
            expect.objectContaining({ delivery: 'ftp', ftp: expect.objectContaining({ host: 'ftp.juwai.com' }) }),
        );
    });
});
