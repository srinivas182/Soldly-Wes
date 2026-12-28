import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/layouts/storefront-layout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import PropertyPhotos from './property-photos';

const photos = [
    { id: 1, src: '/p/1.jpg', srcset: '/p/1.jpg 1600w', alt: 'Front of the property', altered: false },
    { id: 2, src: '/p/2.jpg', srcset: '/p/2.jpg 1600w', alt: 'Kitchen', altered: true },
];

describe('Full-size photos page (Sprint 68.1, Wes)', () => {
    it('shows every photo full width, then the floor plans, with a way back', () => {
        render(
            <PropertyPhotos
                address="12 Harbour St, Manly NSW 2095"
                listingUrl="/property/x"
                photos={photos}
                floorPlans={[
                    { id: 3, src: '/p/plan.jpg', pdf: false },
                    { id: 4, src: '/p/plan.pdf', pdf: true },
                ]}
            />,
        );
        expect(screen.getByRole('heading', { level: 1, name: '12 Harbour St, Manly NSW 2095' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Back to the listing/ })).toHaveAttribute('href', '/property/x');
        expect(screen.getByRole('img', { name: 'Kitchen' })).toHaveAttribute('src', '/p/2.jpg');
        expect(screen.getByText('Photo 2 of 2')).toBeInTheDocument();
        expect(screen.getByText('Digitally altered')).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Floor plans' }).closest('section')).toHaveAttribute('id', 'floor-plans');
        expect(screen.getByRole('img', { name: 'Floor plan 1' })).toHaveAttribute('src', '/p/plan.jpg');
        expect(screen.getByRole('link', { name: /Open floor plan 2 \(PDF\)/ })).toHaveAttribute('href', '/p/plan.pdf');
        expect(screen.getByRole('link', { name: /2 floor plans/ })).toHaveAttribute('href', '#floor-plans');
    });

    it('says so when there are no photos yet', () => {
        render(<PropertyPhotos address="1 Test St" listingUrl="/property/y" photos={[]} floorPlans={[]} />);
        expect(screen.getByText('There are no photos of this home yet.')).toBeInTheDocument();
    });
});
