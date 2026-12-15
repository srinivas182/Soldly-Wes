import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { EveryPackage, PackageCards, packageLines } from './price-cards';

describe('package lines (Sprint 47.0)', () => {
    it('puts the lines from the package settings first and drops typed repeats', () => {
        expect(
            packageLines({
                included: ['20 AI photo enhancements, honestly labelled'],
                features: ['20 ai photo enhancements, honestly labelled', 'Floor plan'],
            }),
        ).toEqual(['20 AI photo enhancements, honestly labelled', 'Floor plan']);
        expect(packageLines({ features: ['Floor plan'] })).toEqual(['Floor plan']);
    });

    it('shows them on the package cards, and what every package includes', () => {
        render(
            <>
                <PackageCards
                    startUrl="/start"
                    packages={[
                        {
                            slug: 'p',
                            name: 'Premium',
                            summary: 's',
                            price_cents: 100,
                            is_addon: false,
                            billing_note: '',
                            features: ['Floor plan'],
                            highlighted: false,
                            included: ['Your own enquiry phone number, so yours stays private'],
                        },
                    ]}
                />
                <EveryPackage items={[{ title: 'Videos and social posts', body: 'A video of your home.' }]} />
            </>,
        );
        expect(screen.getByText('Your own enquiry phone number, so yours stays private')).toBeInTheDocument();
        expect(screen.getByText('Floor plan')).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Every package includes' })).toBeInTheDocument();
        expect(screen.getByText('Videos and social posts.')).toBeInTheDocument();
    });

    it('shows nothing when there is nothing every package includes', () => {
        const { container } = render(<EveryPackage items={[]} />);
        expect(container).toBeEmptyDOMElement();
    });
});
