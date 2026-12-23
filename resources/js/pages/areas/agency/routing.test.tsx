import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: vi.fn(), put: vi.fn() },
    useForm: (data: Record<string, unknown>) => ({
        data,
        setData: vi.fn(),
        put: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
        transform: vi.fn(),
    }),
    usePage: () => ({
        url: '/agency/team/routing',
        props: { auth: { user: { name: 'Pat', email: 'p@example.com' } }, areas: [], errors: {}, flash: {} },
    }),
}));

import Routing from './routing';

describe('Lead routing (Sprint 57.3)', () => {
    it('shows one part at a time with the numbers above', () => {
        render(
            <Routing
                agents={[
                    {
                        user_id: 1,
                        name: 'Sam Reid',
                        office_id: null,
                        suburbs: [],
                        property_types: [],
                        working: true,
                        away_until: null,
                        cover_user_id: null,
                        lead_cap: 5,
                        available: true,
                    },
                ]}
                rules={[]}
                offices={[]}
                sources={{ portal: 'Portal' }}
                property_types={{ house: 'House' }}
                reply_minutes={15}
                recent={[]}
                by_source={[]}
                by_agent={[]}
                appraisal_sharing={{ mode: 'rules', agent_id: null, options: { rules: 'By our lead rules' } }}
                can_edit
            />,
        );
        expect(screen.getByText('Agents taking leads').nextSibling).toHaveTextContent('1');
        expect(screen.getByText(/at most 5 unanswered/)).toBeInTheDocument();
        expect(screen.queryByText('No leads in the last 30 days.')).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Recent leads' }));
        expect(screen.getByText('No leads in the last 30 days.')).toBeInTheDocument();
    });
});
