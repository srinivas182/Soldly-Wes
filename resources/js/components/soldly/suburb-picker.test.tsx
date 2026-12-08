import { act, fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { SuburbPicker } from './suburb-picker';

describe('SuburbPicker', () => {
    it('adds suburbs from suggestions and removes them', async () => {
        vi.useFakeTimers();
        const onChange = vi.fn();
        const fetchSuburbs = vi.fn().mockResolvedValue([
            { id: 1, label: 'Seaview VIC 3999' },
            { id: 2, label: 'Seaview Downs SA 5049' },
        ]);
        const { rerender } = render(<SuburbPicker value={[]} onChange={onChange} fetchSuburbs={fetchSuburbs} />);

        fireEvent.change(screen.getByRole('combobox'), { target: { value: 'seav' } });
        await act(async () => {
            await vi.advanceTimersByTimeAsync(250);
        });
        fireEvent.keyDown(screen.getByRole('combobox'), { key: 'ArrowDown' });
        fireEvent.keyDown(screen.getByRole('combobox'), { key: 'Enter' });
        expect(onChange).toHaveBeenCalledWith([{ id: 2, label: 'Seaview Downs SA 5049' }]);

        rerender(<SuburbPicker value={[{ id: 2, label: 'Seaview Downs SA 5049' }]} onChange={onChange} fetchSuburbs={fetchSuburbs} />);
        fireEvent.click(screen.getByRole('button', { name: 'Remove Seaview Downs SA 5049' }));
        expect(onChange).toHaveBeenLastCalledWith([]);
        vi.useRealTimers();
    });
});
