import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { ContactCard, type ListingContact } from './listing-page';

const owner: ListingContact = { kind: 'seller', name: 'The owner', title: 'Selling privately', agency: null, photo: null, phone: null };

describe('ContactCard with a private number (Sprint 71.10)', () => {
    it('lets buyers call or text the owner through the private number', () => {
        render(<ContactCard contact={owner} line={{ number: '0491 570 006', tel: '+61491570006', code: null, texts: true }} />);
        expect(screen.getByRole('link', { name: 'Call 0491 570 006' })).toHaveAttribute('href', 'tel:+61491570006');
        expect(screen.getByRole('link', { name: 'Text 0491 570 006' })).toHaveAttribute('href', 'sms:+61491570006');
        expect(screen.getByText(/whose own number stays private/)).toBeInTheDocument();
    });

    it('gives the code on the shared number, and calls only', () => {
        render(<ContactCard contact={owner} line={{ number: '02 9123 4567', tel: '+61291234567,,,1234', code: '1234', texts: false }} />);
        expect(screen.getByText(/Key in code 1234 when asked/)).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: /^Text/ })).not.toBeInTheDocument();
    });
});
