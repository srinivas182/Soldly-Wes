import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import Privacy from './privacy';

vi.mock('@/components/soldly/legal-page', () => ({ LegalPage: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/lib/sre-partner', () => ({ useSrePartner: () => ({ name: 'socialrealestate.ai', legalName: null, abn: null }) }));
vi.mock('@inertiajs/react', () => ({ Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a> }));

const legal = { entity_name: 'SoldSolo Pty Ltd', abn: null, reviewed: false, updated: '21 December 2026' };
const contact = { privacy_email: 'privacy@soldsolo.test' };

describe('Privacy policy (Sprint 50.13)', () => {
    it('names the AI and voice providers and where they run', () => {
        render(
            <Privacy
                legal={legal}
                contact={contact}
                processing={{
                    ai: { name: 'Anthropic (Claude)', where: 'outside Australia, mainly in the United States', overseas: true },
                    voice: [
                        { name: 'OpenAI', where: 'in the United States', overseas: true },
                        { name: 'Amazon Transcribe', where: 'in Australia (Sydney)', overseas: false },
                    ],
                    countries: ['the United States'],
                }}
            />,
        );
        expect(
            screen.getByText(/The AI is provided by Anthropic \(Claude\) and runs outside Australia, mainly in the United States\./),
        ).toBeInTheDocument();
        expect(screen.getByText(/OpenAI, in the United States, or Amazon Transcribe, in Australia \(Sydney\)/)).toBeInTheDocument();
        expect(screen.getByText(/most likely to be in the United States/)).toBeInTheDocument();
        expect(screen.queryByText(/Amazon Bedrock in Australia/)).not.toBeInTheDocument();
    });

    it('says when AI is off and nothing goes overseas but email, bot protection, calls and texts', () => {
        render(<Privacy legal={legal} contact={contact} processing={{ ai: null, voice: [], countries: [] }} />);
        expect(screen.getByText(/The AI features are switched off at the moment\./)).toBeInTheDocument();
        expect(screen.queryByText(/Speaking instead of typing/)).not.toBeInTheDocument();
        expect(screen.getByText(/limited to email delivery, bot protection, and phone calls and texts/)).toBeInTheDocument();
    });
});
