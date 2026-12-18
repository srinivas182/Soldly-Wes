import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import DeleteUser from './delete-user';

vi.mock('@inertiajs/react', () => ({
    useForm: () => ({
        data: { password: '' },
        setData: vi.fn(),
        delete: vi.fn(),
        processing: false,
        reset: vi.fn(),
        errors: {},
        clearErrors: vi.fn(),
    }),
}));

describe('DeleteUser', () => {
    it('puts the warning and the button side by side in one compact panel (tester report, 18 Dec 2026)', () => {
        render(<DeleteUser />);
        const button = screen.getByRole('button', { name: 'Delete account' });
        const panel = button.parentElement!;

        expect(panel).toHaveClass('sm:flex-row', 'sm:items-center');
        expect(panel).toHaveTextContent('This cannot be undone.');
        // Dark red on pale red reads at 7:1 or better; the old red-600 was below 4.5:1.
        expect(screen.getByText('Warning').parentElement).toHaveClass('text-red-800');
    });
});
