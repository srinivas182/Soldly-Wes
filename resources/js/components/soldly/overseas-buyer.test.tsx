import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { convert, CurrencyPrice, LanguageLinks } from './overseas-buyer';

describe('Overseas buyers', () => {
    it('rounds converted prices sensibly', () => {
        expect(convert(1_000_000, 4.7801)).toBe(4_780_000);
        expect(convert(650_000, 0.6612)).toBe(429_800);
    });

    it('shows the price in the chosen currency and the foreign-buyer rule for established homes', () => {
        render(<CurrencyPrice money={{ aud: 1_000_000, currency: 'AUD', rates: { USD: 0.66, CNY: 4.75 }, foreign_buyers: false }} />);
        expect(screen.queryByText(/at today’s Reserve Bank rate/)).not.toBeInTheDocument();
        fireEvent.change(screen.getByLabelText(/See the price in/), { target: { value: 'CNY' } });
        expect(screen.getByText(/About .*4,750,000 at today’s Reserve Bank rate/)).toBeInTheDocument();
        expect(screen.getByText(/Foreign buyers generally can’t buy established homes/)).toBeInTheDocument();
    });

    it('links to approved languages only', () => {
        render(
            <LanguageLinks languages={{ 'zh-Hans': { name: 'Simplified Chinese', native: '简体中文' } }} available={['zh-Hans']} current={null} />,
        );
        expect(screen.getByRole('link', { name: '简体中文' })).toHaveAttribute('href', '?lang=zh-Hans');
        expect(screen.queryByRole('link', { name: 'English' })).not.toBeInTheDocument();
    });
});
