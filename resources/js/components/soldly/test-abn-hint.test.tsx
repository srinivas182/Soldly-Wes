import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { TEST_ABN, TestAbnHint } from './test-abn-hint';

const page = vi.hoisted(() => ({ props: { demo: null as unknown } }));
vi.mock('@inertiajs/react', () => ({ usePage: () => page }));

describe('TestAbnHint', () => {
    beforeEach(() => {
        page.props.demo = null;
    });

    it('shows nothing on the live site', () => {
        const { container } = render(<TestAbnHint onUse={vi.fn()} />);
        expect(container).toBeEmptyDOMElement();
    });

    it('gives testers the test ABN on the demo site, and fills the box', () => {
        page.props.demo = { accounts: [] };
        const use = vi.fn();
        render(<TestAbnHint onUse={use} />);

        expect(screen.getByText(TEST_ABN)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Use it' }));
        expect(use).toHaveBeenCalledWith('51 824 753 556');
    });
});
