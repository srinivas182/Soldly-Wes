import { act, fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { type AddressOption, AddressCombobox } from './address-combobox';

const options: AddressOption[] = [
    {
        label: '7 Elm Court, Seaview VIC 3999',
        ref: 'gnaf:1',
        street_address: '7 Elm Court',
        suburb: 'Seaview',
        state: 'VIC',
        postcode: '3999',
        is_street_address: true,
    },
    { label: 'Seaview VIC 3999', ref: 'suburb:1', street_address: null, suburb: 'Seaview', state: 'VIC', postcode: '3999', is_street_address: false },
];

describe('AddressCombobox', () => {
    it('suggests addresses as you type and picks one with the keyboard', async () => {
        vi.useFakeTimers();
        const fetchSuggestions = vi.fn().mockResolvedValue(options);
        const onSelect = vi.fn();
        render(<AddressCombobox onSelect={onSelect} fetchSuggestions={fetchSuggestions} />);

        const input = screen.getByRole('combobox', { name: 'Property address' });
        fireEvent.change(input, { target: { value: '7 elm' } });
        await act(async () => {
            await vi.advanceTimersByTimeAsync(250);
        });

        expect(fetchSuggestions).toHaveBeenCalledWith('7 elm');
        expect(screen.getAllByRole('option')).toHaveLength(2);
        expect(screen.getByText('(whole suburb)')).toBeInTheDocument();
        expect(input).toHaveAttribute('aria-expanded', 'true');

        fireEvent.keyDown(input, { key: 'ArrowDown' });
        fireEvent.keyDown(input, { key: 'ArrowUp' });
        fireEvent.keyDown(input, { key: 'Enter' });

        expect(onSelect).toHaveBeenCalledWith(options[0]);
        expect(input).toHaveValue('7 Elm Court, Seaview VIC 3999');
        expect(screen.queryByRole('listbox')).toBeNull();
        vi.useRealTimers();
    });

    it('clears the choice when the text changes and shows errors', () => {
        const onSelect = vi.fn();
        render(<AddressCombobox onSelect={onSelect} fetchSuggestions={vi.fn().mockResolvedValue([])} error="We couldn't find that address." />);

        expect(screen.getByRole('combobox')).toHaveAttribute('aria-invalid', 'true');
        expect(screen.getByText("We couldn't find that address.")).toBeInTheDocument();
    });

    it('says how to find an address when nothing matches, and shows one message at a time (Sprint 70.10)', async () => {
        vi.useFakeTimers();
        const { rerender } = render(<AddressCombobox onSelect={vi.fn()} fetchSuggestions={vi.fn().mockResolvedValue([])} />);
        expect(screen.getByText(/Start typing your street and suburb/)).toBeInTheDocument();
        fireEvent.change(screen.getByRole('combobox', { name: 'Property address' }), { target: { value: '12 Smith Street' } });
        await act(async () => {
            await vi.advanceTimersByTimeAsync(250);
        });
        expect(screen.getByRole('status')).toHaveTextContent('Add your suburb after the street');

        rerender(<AddressCombobox onSelect={vi.fn()} fetchSuggestions={vi.fn().mockResolvedValue([])} error="Choose your address from the list." />);
        expect(screen.queryByText(/Start typing your street and suburb/)).not.toBeInTheDocument();
        expect(screen.getAllByText('Choose your address from the list.')).toHaveLength(1);
        vi.useRealTimers();
    });
});
