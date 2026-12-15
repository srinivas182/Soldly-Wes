import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

let props: Record<string, unknown> = {};
vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props }) }));

import { SrePartnerBadge, SreSupportNote } from './sre-partner-badge';

describe('SrePartnerBadge', () => {
    it('shows SRE as its own business: name, Partner label, its own site in a new tab', () => {
        props = {};
        render(<SrePartnerBadge />);
        const link = screen.getByRole('link');
        expect(link).toHaveAttribute('href', 'https://socialrealestate.ai');
        expect(link).toHaveAttribute('target', '_blank');
        expect(link).toHaveAttribute('rel', 'noopener noreferrer');
        expect(link).toHaveTextContent('socialrealestate.ai');
        expect(link).toHaveTextContent('Partner');
        expect(link).toHaveTextContent('separate business');
    });

    it('uses the logo and support email HQ set', () => {
        props = {
            srePartner: {
                name: 'socialrealestate.ai',
                website: 'https://socialrealestate.ai',
                legalName: 'Social Real Estate Pty Ltd',
                abn: null,
                supportEmail: 'help@socialrealestate.ai',
                logo: 'https://socialrealestate.ai/logo.svg',
                disclosure: 'socialrealestate.ai is run by Social Real Estate Pty Ltd, a separate business.',
            },
        };
        render(
            <>
                <SrePartnerBadge />
                <SreSupportNote />
            </>,
        );
        expect(screen.getByRole('img', { name: 'socialrealestate.ai' })).toHaveAttribute('src', 'https://socialrealestate.ai/logo.svg');
        expect(screen.getByRole('link', { name: 'help@socialrealestate.ai' })).toHaveAttribute('href', 'mailto:help@socialrealestate.ai');
    });
});
