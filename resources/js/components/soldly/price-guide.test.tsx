import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { PriceGuide } from './price-guide';

describe('Agent price guide (Sprint 67.1, Wes)', () => {
    it('opens the PDF on the page with a download button', () => {
        render(
            <PriceGuide
                guide={{ url: '/listing-photos/abc/5/file.pdf', label: 'Agent price guide' }}
                address="9 Beaumont Avenue, Charlemont VIC 3217"
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: /Agent price guide/ }));

        const dialog = screen.getByRole('dialog', { name: 'Agent price guide' });
        expect(dialog).toHaveTextContent('9 Beaumont Avenue, Charlemont VIC 3217');
        expect(dialog.querySelector('object')).toHaveAttribute('data', '/listing-photos/abc/5/file.pdf');
        expect(screen.getByRole('link', { name: 'Download' })).toHaveAttribute('href', '/listing-photos/abc/5/file.pdf?download=1');
        fireEvent.click(screen.getByRole('button', { name: 'Close' }));
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });
});
