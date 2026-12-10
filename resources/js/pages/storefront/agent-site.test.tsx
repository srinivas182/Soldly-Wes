import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

const page = {
    props: {
        auth: { user: null },
        flash: { status: null as string | null },
        turnstileSiteKey: null,
        storefront: {
            id: 2,
            name: 'Harbour Network',
            tagline: null,
            logo_url: null,
            primary_color: '#1F5C4A',
            is_house: false,
            agency_name: 'Harbour Network',
        },
    },
};

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }: { children?: React.ReactNode }) => <>{children}</>,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    usePage: () => page,
    useForm: (initial: Record<string, unknown>) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setAll] = useState(initial);

        return {
            data,
            errors: {},
            processing: false,
            setData: (k: string, v: unknown) => setAll((d) => ({ ...d, [k]: v })),
            post: vi.fn(),
            reset: vi.fn(),
        };
    },
}));

import AgentSite from './agent-site';

describe('Agent page', () => {
    it('shows the agent, their reviews, and switches the form to an appraisal request', () => {
        render(
            <AgentSite
                agent={{
                    slug: 'jane-smith',
                    name: 'Jane Smith',
                    title: 'Sales agent',
                    headline: 'Manly specialist',
                    bio: 'Ten years selling.',
                    areas: ['Manly', 'Fairlight'],
                    languages: ['English', 'Greek'],
                    phone: '0400 111 222',
                    licence: '20123',
                    photo_url: null,
                    hero_url: null,
                    accent_color: null,
                    path: '/agents/jane-smith',
                }}
                listings={[]}
                sold={[]}
                figures={null}
                reviews={{ count: 0, average: null, items: [] }}
                own_domain={false}
            />,
        );
        expect(screen.getByRole('heading', { level: 1, name: 'Jane Smith' })).toBeInTheDocument();
        expect(screen.getByText('Manly specialist')).toBeInTheDocument();
        expect(screen.getByText(/Speaks English, Greek/)).toBeInTheDocument();
        expect(screen.getByText(/Nothing on the market right now/)).toBeInTheDocument();
        expect(screen.queryByLabelText('Address of the home')).not.toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('Ask for an appraisal'));
        expect(screen.getByLabelText('Address of the home')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Ask for an appraisal' })).toBeInTheDocument();
    });
});
