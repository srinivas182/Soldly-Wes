import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { QuickAddDialog } from './quick-add';

const { formPost, copilot } = vi.hoisted(() => ({ formPost: vi.fn(), copilot: vi.fn() }));

vi.mock('@/lib/copilot', () => ({ copilot }));
vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');
    return {
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, set] = useState(initial);
            return {
                data,
                setData: (k: keyof T | ((d: T) => T), v?: unknown) => set((d) => (typeof k === 'function' ? k(d) : { ...d, [k]: v })),
                post: formPost,
                transform: vi.fn(),
                processing: false,
                errors: {},
            };
        },
    };
});

describe('Quick add (Sprint 50.7)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => ({
                ok: true,
                json: async () => ({ matches: [{ id: 3, name: 'Kim Park', email: null, mobile: '0412 555 222', kind: 'Vendor' }] }),
            })),
        );
    });

    it('fills in the form from a few words, then adds the seller to the pipeline', async () => {
        copilot.mockImplementation(async (_area: string, path: string) =>
            path === '/'
                ? { voice: false }
                : {
                      request: {
                          id: 1,
                          status: 'done',
                          json: {
                              type: 'seller',
                              name: 'Kim Park',
                              phone: '0412 555 222',
                              address: '12 Wren Street',
                              follow_up: 'Call back',
                              due: '2027-01-08',
                          },
                      },
                  },
        );
        render(<QuickAddDialog area="agent" onClose={vi.fn()} />);
        fireEvent.change(screen.getByLabelText('What happened'), { target: { value: 'met kim at 12 wren st, call friday' } });
        fireEvent.click(screen.getByRole('button', { name: 'Fill in' }));
        await waitFor(() => expect(screen.getByLabelText('Address of their home')).toHaveValue('12 Wren Street'));
        expect(screen.getByLabelText('Name')).toHaveValue('Kim Park');
        expect(screen.getByLabelText('Follow up (optional)')).toHaveValue('Call back');
        expect(screen.queryByRole('button', { name: 'Speak instead' })).not.toBeInTheDocument(); // voice not switched on

        await act(async () => {
            await new Promise((r) => setTimeout(r, 450));
        });
        expect(screen.getByText(/Already in your contacts/)).toHaveTextContent('Kim Park');

        fireEvent.click(screen.getByRole('button', { name: 'Add to the pipeline' }));
        expect(formPost).toHaveBeenCalledWith('/agent/quick-add', expect.objectContaining({ onSuccess: expect.any(Function) }));
    });

    it('switches to a buyer, which needs no address', () => {
        copilot.mockResolvedValue({ voice: false });
        render(<QuickAddDialog area="agency" onClose={vi.fn()} />);
        fireEvent.click(screen.getByRole('radio', { name: 'Buyer' }));
        expect(screen.queryByLabelText('Address of their home')).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Add to contacts' })).toBeInTheDocument();
    });
});
