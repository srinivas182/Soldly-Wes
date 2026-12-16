import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const { put } = vi.hoisted(() => ({ put: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { put } }));

import { PackageJobsChecklist } from './package-jobs';

describe('Package jobs on a listing (Sprint 15C.3)', () => {
    it('counts what is done and ticks a job off', () => {
        render(
            <PackageJobsChecklist
                base="/agency/listings/L1"
                data={{
                    package: 'Helping Hand',
                    level: 'Agent-assisted',
                    jobs: [
                        { key: 'photos', label: 'Professional photos', done: true },
                        { key: 'negotiate', label: 'Negotiate offers', done: false },
                    ],
                }}
            />,
        );
        expect(screen.getByRole('heading', { name: 'Helping Hand · Agent-assisted: 1 of 2 done' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('checkbox', { name: 'Negotiate offers' }));
        expect(put).toHaveBeenCalledWith('/agency/listings/L1/package-jobs', { job: 'negotiate', done: true }, { preserveScroll: true });
    });

    it('says the seller runs things for a You sell it package', () => {
        render(<PackageJobsChecklist base="/x" data={{ package: 'Basic', level: 'You sell it', jobs: [] }} />);
        expect(screen.getByText('The seller runs the inspections and talks to buyers.')).toBeInTheDocument();
    });
});
