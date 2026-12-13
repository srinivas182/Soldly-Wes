import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();
const routerPut = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: (...a: unknown[]) => routerPost(...a), put: (...a: unknown[]) => routerPut(...a) },
    usePage: () => ({
        url: '/agency/agent-websites',
        props: {
            auth: { user: { name: 'Wes', email: 'w@example.com' } },
            currentAgency: { id: 1, name: 'Geelong', role: 'principal' },
            areas: [],
            errors: {},
            flash: {},
        },
    }),
}));

import AgentWebsites, { type AgentWebsitesProps } from './agent-websites';

const props: AgentWebsitesProps = {
    rules: {
        lock: 'content',
        approval: true,
        locks: { content: 'Agents change text and photos only', layout: 'Agents can also add sections', full: 'Agents can also change the look' },
        can_change: true,
    },
    billed: 2,
    agents: [
        { user_id: 1, name: 'Sam Agent', site_id: 4, status: 'live', url: 'https://geelong.example/agents/sam-agent', completeness: 75 },
        { user_id: 2, name: 'Jo Agent', site_id: 5, status: 'draft', url: null, completeness: 25 },
    ],
    waiting: [
        {
            id: 9,
            title: 'Home',
            agent: 'Jo Agent',
            first: true,
            requested_at: '2026-12-14T00:00:00Z',
            preview: '/agency/agent-websites/pages/9/preview',
        },
    ],
};

describe('Agent websites', () => {
    beforeEach(() => {
        routerPost.mockClear();
        routerPut.mockClear();
    });

    it('approves or sends back waiting changes', () => {
        render(<AgentWebsites {...props} />);
        expect(screen.getByText(/Their first publish/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Approve and publish' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/agent-websites/pages/9/approve', {}, { preserveScroll: true });
        fireEvent.click(screen.getByRole('button', { name: 'Send back' }));
        fireEvent.change(screen.getByLabelText('What should they change?'), { target: { value: 'Add your licence number.' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send back with this note' }));
        expect(routerPost).toHaveBeenLastCalledWith(
            '/agency/agent-websites/pages/9/send-back',
            { note: 'Add your licence number.' },
            { preserveScroll: true },
        );
    });

    it('lists agents with how complete each site is and sets the rules', () => {
        render(<AgentWebsites {...props} />);
        expect(screen.getByText('Live · 75% complete')).toBeInTheDocument();
        expect(screen.getByText('Draft, not live · 25% complete')).toBeInTheDocument();
        expect(screen.getByText('2 agents count on your plan: those whose website is live.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('radio', { name: 'Agents can also add sections' }));
        expect(routerPut).toHaveBeenCalledWith('/agency/agent-websites/rules', { lock: 'layout', approval: true }, { preserveScroll: true });
    });
});
