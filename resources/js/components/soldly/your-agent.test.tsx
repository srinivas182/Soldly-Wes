import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { post: (...a: unknown[]) => post(...a) } }));

import { YourAgent } from './your-agent';

describe('Your agent on the seller home (Sprint 70.2)', () => {
    it('invites a seller without an agent to a free estimate or a local agent', () => {
        render(
            <YourAgent agent={null} helpLinks={{ appraisal: 'https://soldsolo.test/appraisal', estimate: 'https://homes.soldsolo.test/estimate' }} />,
        );
        expect(screen.getByRole('heading', { name: 'Want an expert on your side?' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Get a free price estimate' })).toHaveAttribute('href', 'https://homes.soldsolo.test/estimate');
        expect(screen.getByRole('link', { name: 'Ask a local agent' })).toHaveAttribute('href', 'https://soldsolo.test/appraisal');
    });

    it('says an agent is being found', () => {
        render(<YourAgent agent={{ state: 'finding', suburb: 'Manly', asked: null }} />);
        expect(screen.getByRole('heading', { name: 'We’re finding you an agent in Manly' })).toBeInTheDocument();
    });

    it('shows the agent with call and email, and the one free switch', () => {
        render(
            <YourAgent
                agent={{
                    state: 'connected',
                    name: 'Sam Lee',
                    agency: 'Harbour Realty',
                    email: 'sam@harbour.test',
                    phone: '0400 111 222',
                    since: null,
                    canSwitch: true,
                }}
            />,
        );
        expect(screen.getByRole('heading', { name: 'Sam Lee, Harbour Realty' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Call 0400 111 222' })).toHaveAttribute('href', 'tel:0400111222');
        expect(screen.getByRole('link', { name: 'Email Sam Lee' })).toHaveAttribute('href', 'mailto:sam@harbour.test');

        fireEvent.click(screen.getByRole('button', { name: 'Not the right fit? Switch agent' }));
        expect(screen.getByText(/You can switch once, free./)).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText(/What wasn’t right?/), { target: { value: 'Never called' } });
        fireEvent.click(screen.getByRole('button', { name: 'Find me another agent' }));
        expect(post).toHaveBeenCalledWith('/seller/agent/switch', { reason: 'Never called' }, expect.objectContaining({ preserveScroll: true }));
    });

    it('hides the switch once it has been used', () => {
        render(
            <YourAgent
                agent={{ state: 'connected', name: 'Aisha', agency: 'Bay Realty', email: 'a@bay.test', phone: null, since: null, canSwitch: false }}
            />,
        );
        expect(screen.queryByRole('button', { name: /Switch agent/ })).toBeNull();
        expect(screen.queryByRole('link', { name: /Call/ })).toBeNull();
    });
});
