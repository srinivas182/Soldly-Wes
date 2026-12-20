import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { PipelineViews } from './pipeline-views';

const { get, post, del } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), del: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { get, post, delete: del } }));

const presets = { hot: 'Hot sellers', overdue: 'Overdue' };

describe('Pipeline views (Sprint 50.9)', () => {
    beforeEach(() => vi.clearAllMocks());

    it('switches to a built-in or saved view and marks the current one', () => {
        render(
            <PipelineViews
                base="/agent/pipeline"
                filters={{ preset: 'overdue', view: 'board' }}
                presets={presets}
                views={[{ id: 4, name: 'Team overdue', filters: { preset: 'overdue' }, agency: true }]}
                canShare={false}
            />,
        );
        expect(screen.getByRole('button', { name: 'Overdue' })).toHaveAttribute('aria-current', 'true');
        expect(screen.queryByRole('button', { name: 'Remove the view Team overdue' })).not.toBeInTheDocument(); // agency views are the principal's
        fireEvent.click(screen.getByRole('button', { name: 'Hot sellers' }));
        expect(get).toHaveBeenCalledWith('/agent/pipeline', { view: 'board', preset: 'hot' }, { preserveScroll: true });
    });

    it('saves the current filters as a view for the agency', () => {
        render(<PipelineViews base="/agency/pipeline" filters={{ agent: 3, preset: 'hot' }} presets={presets} views={[]} canShare />);
        fireEvent.click(screen.getByRole('button', { name: 'Save this view' }));
        fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Sam hot' } });
        fireEvent.click(screen.getByLabelText('For the whole agency'));
        fireEvent.click(screen.getByRole('button', { name: 'Save' }));
        expect(post).toHaveBeenCalledWith(
            '/agency/pipeline/views',
            { name: 'Sam hot', agency: true, filters: { agent: 3, office: undefined, source: undefined, view: undefined, preset: 'hot' } },
            expect.objectContaining({ preserveScroll: true }),
        );
    });
});
