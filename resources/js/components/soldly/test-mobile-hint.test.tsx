import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { TEST_MOBILE, TestMobileHint } from './test-mobile-hint';

const page = vi.hoisted(() => ({ props: { demo: null as unknown } }));
vi.mock('@inertiajs/react', () => ({ usePage: () => page }));

describe('TestMobileHint', () => {
    beforeEach(() => {
        page.props.demo = null;
    });

    it('shows nothing on the live site', () => {
        const { container } = render(<TestMobileHint onUse={vi.fn()} />);
        expect(container).toBeEmptyDOMElement();
    });

    it('gives testers a mobile and the demo code, and fills the box', () => {
        page.props.demo = { mobile_code: '123456' };
        const use = vi.fn();
        render(<TestMobileHint onUse={use} />);

        expect(screen.getByText(TEST_MOBILE)).toBeInTheDocument();
        expect(screen.getByText('123456')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Use it' }));
        expect(use).toHaveBeenCalledWith('0412 345 678');
    });

    it('points to Messages sent when there is no fixed code', () => {
        page.props.demo = { mobile_code: null };
        render(<TestMobileHint />);
        expect(screen.getByText(/find the code in Messages sent/)).toBeInTheDocument();
    });
});
