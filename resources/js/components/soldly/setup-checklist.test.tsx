import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

import { type Checklist, SetupChecklist } from './setup-checklist';

const checklist: Checklist = {
    name: 'seller_onboarding',
    completed: 1,
    total: 3,
    percent: 33,
    nextStep: 'phone',
    steps: [
        { key: 'email', label: 'Verify your email', description: 'x', actionUrl: '/verify-email', complete: true },
        { key: 'phone', label: 'Add your phone number', description: 'Buyers reach you privately.', actionUrl: '/settings/profile', complete: false },
        { key: 'listing', label: 'Create your listing', description: 'Soon.', actionUrl: null, complete: false },
    ],
};

describe('SetupChecklist', () => {
    it('shows progress, marks the next step and links to it', () => {
        render(<SetupChecklist checklist={checklist} />);

        expect(screen.getByText('Finish setting up: 1 of 3 done')).toBeInTheDocument();
        expect(screen.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '33');
        expect(screen.getByText('Add your phone number').closest('li')).toHaveAttribute('aria-current', 'step');
        expect(screen.getAllByRole('link', { name: 'Do this now' })).toHaveLength(1);
        expect(screen.getByText('(done)', { exact: false })).toBeInTheDocument();
    });

    it('hides itself when everything is done', () => {
        const { container } = render(<SetupChecklist checklist={{ ...checklist, completed: 3 }} />);
        expect(container).toBeEmptyDOMElement();
    });
});
