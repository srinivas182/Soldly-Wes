import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { FaqList } from './faq';

const items = [
    { question: 'How long is the trial?', answer: 'Fourteen days.' },
    { question: 'Can I cancel?', answer: 'Any time.' },
];

describe('FAQ cards (Sprint 70.7)', () => {
    it('puts the cards in two columns on wider screens when asked', () => {
        const { container } = render(<FaqList items={items} columns={2} />);
        expect(container.firstElementChild).toHaveClass('md:grid-cols-2');
        expect(screen.getByRole('heading', { name: 'Can I cancel?' })).toBeInTheDocument();
    });

    it('keeps one column by default', () => {
        const { container } = render(<FaqList items={items} />);
        expect(container.firstElementChild).toHaveClass('space-y-3');
    });
});
