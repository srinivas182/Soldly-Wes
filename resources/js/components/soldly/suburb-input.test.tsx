import { act, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

import { SuburbInput } from './suburb-input';

function Box({ fetchSuburbs }: { fetchSuburbs: (url: string, q: string) => Promise<{ id: number; label: string }[]> }) {
    const [value, setValue] = useState('');
    return <SuburbInput label="Suburb or postcode" value={value} onChange={setValue} suggestUrl="/suggest/suburbs" fetchSuburbs={fetchSuburbs} />;
}

describe('Suburb box', () => {
    it('suggests real suburbs as you type and fills in the one picked', async () => {
        vi.useFakeTimers();
        const fetchSuburbs = vi.fn().mockResolvedValue([
            { id: 1, label: 'Manly NSW 2095' },
            { id: 2, label: 'Manly QLD 4179' },
        ]);
        render(<Box fetchSuburbs={fetchSuburbs} />);
        const input = screen.getByRole('combobox', { name: 'Suburb or postcode' });
        fireEvent.change(input, { target: { value: 'man' } });
        await act(async () => {
            await vi.advanceTimersByTimeAsync(250);
        });
        expect(fetchSuburbs).toHaveBeenCalledWith('/suggest/suburbs', 'man');
        expect(screen.getByRole('option', { name: 'Manly QLD 4179' })).toBeInTheDocument();

        fireEvent.keyDown(input, { key: 'ArrowDown' });
        fireEvent.keyDown(input, { key: 'Enter' });
        expect(input).toHaveValue('Manly QLD 4179');
        expect(screen.queryByRole('listbox')).not.toBeInTheDocument();
        vi.useRealTimers();
    });

    it('does not look anything up for one letter', async () => {
        vi.useFakeTimers();
        const fetchSuburbs = vi.fn().mockResolvedValue([]);
        render(<Box fetchSuburbs={fetchSuburbs} />);
        fireEvent.change(screen.getByRole('combobox'), { target: { value: 'm' } });
        await act(async () => {
            await vi.advanceTimersByTimeAsync(250);
        });
        expect(fetchSuburbs).not.toHaveBeenCalled();
        vi.useRealTimers();
    });
});
