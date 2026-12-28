import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }: { href: string; children: ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    usePage: () => ({ props: { brand: { name: 'SoldSolo' } } }),
}));
vi.mock('@/layouts/platform-layout', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/marketing/demo-link', () => ({
    DemoLink: ({ children }: { children: ReactNode }) => <a href="/demo">{children}</a>,
}));

import HowItWorks from './how-it-works';

describe('How it works wording (Sprint 65.2)', () => {
    it('promises live within 3 days, three steps, and no absolute claims', () => {
        render(<HowItWorks />);
        expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('From sign-up to live within 3 days.');
        expect(screen.getByRole('heading', { name: /Step 1:\s*Set up your agency/ })).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: /Step 2:\s*Bring your data, or start fresh/ })).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: /Step 3:\s*Go live and say yes to every seller/ })).toBeInTheDocument();
        expect(
            screen.getByText(/Keep your old CRM in sync while your team changes over \(Rex, VaultRE, AgentBox and MRI Eagle\)/),
        ).toBeInTheDocument();
        expect(screen.getByText('Already have listings online? We’ll help you plan the switch so they stay live.')).toBeInTheDocument();
        expect(screen.queryByText(/Nothing is lost/)).not.toBeInTheDocument();
        expect(screen.queryByText(/never see a gap/)).not.toBeInTheDocument();
    });

    it('ends with its own call to action', () => {
        render(<HowItWorks />);
        expect(screen.getByRole('heading', { name: 'Ready to say yes to every seller?' })).toBeInTheDocument();
        expect(screen.getByText(/Launch your own agency or bring your existing one across/)).toBeInTheDocument();
        expect(screen.getByText('No card needed. No setup fee. No lock-in contract.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Start my free trial' })).toHaveAttribute('href', '/agencies/join');
    });
});
