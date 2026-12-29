import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    usePage: () => ({ props: { brand: { name: 'Soldly' } } }),
}));
vi.mock('@/layouts/platform-layout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/pages/platform/features', () => ({ Journey: ({ label }: { label: string }) => <ol aria-label={label} /> }));

import WhyAudience from './why-audience';

describe('Why us, for each segment (Sprint 69.3)', () => {
    it('tells a solo agent what they get and where to start', () => {
        render(<WhyAudience audience="agents" soloFromCents={6900} sellerFromCents={null} sellersOpen={false} />);
        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Your name on the door, without the overheads.');
        expect(screen.getByRole('list', { name: 'A solo agent’s journey' })).toBeInTheDocument();
        expect(screen.getByText(/Plans from \$69 a month/)).toBeInTheDocument();
        expect(screen.getAllByRole('link', { name: 'See solo agent plans' })[0]).toHaveAttribute('href', '/pricing?for=agents');
        expect(screen.queryByRole('link', { name: 'Private sellers' })).not.toBeInTheDocument();
    });

    it('tells a home owner how selling privately works, with help when they want it', () => {
        render(<WhyAudience audience="sellers" soloFromCents={6900} sellerFromCents={76450} sellersOpen />);
        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Sell your home yourself. Never sell it alone.');
        expect(screen.getByText(/Packages from \$764.50/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Get help from a local agent' })).toHaveAttribute('href', '/sell/agent-assisted');
        expect(screen.getByText('Private sellers', { selector: '[aria-current="page"]' })).toBeInTheDocument();
    });
});
