import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { BotText } from '@/components/soldly/bot-widget';

describe('BotText', () => {
    it('shows bold and lists as formatting, not asterisks', () => {
        const { container } = render(<BotText text={'**Private sales**: you keep the fees.\n\n- One balance\n- Top-ups never expire'} />);
        expect(screen.getByText('Private sales').tagName).toBe('STRONG');
        expect(screen.getAllByRole('listitem')).toHaveLength(2);
        expect(container.textContent).not.toContain('**');
    });

    it('never renders HTML from the text', () => {
        const { container } = render(<BotText text={'<img src=x onerror=alert(1)> hello'} />);
        expect(container.querySelector('img')).toBeNull();
    });
});
