import { render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/platform-layout', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));

import Start from './start';

describe('Who is signing up (Sprint 70.6)', () => {
    it('sends agencies, solo agents and buyers to their own sign-up', () => {
        render(<Start houseUrl="https://homes.example" sellersOpen />);
        expect(screen.getByRole('link', { name: /An agency/ })).toHaveAttribute('href', '/agencies/join');
        expect(screen.getByRole('link', { name: /A solo agent/ })).toHaveAttribute('href', '/solo-agents/join');
        expect(screen.getByRole('link', { name: /Buying a home/ })).toHaveAttribute('href', 'https://homes.example/register?for=buyer');
        expect(screen.getByRole('link', { name: /Selling my own home/ })).toHaveAttribute('href', '/features/private-sellers');
    });

    it('sends home owners to local agents while private selling is closed', () => {
        render(<Start houseUrl="https://homes.example" sellersOpen={false} />);
        expect(screen.getByRole('link', { name: /Selling my own home: Find a local agent/ })).toHaveAttribute('href', '/sell');
    });
});
