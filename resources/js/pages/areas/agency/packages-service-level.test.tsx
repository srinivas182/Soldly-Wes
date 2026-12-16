import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn() },
    usePage: () => ({ url: '/agency/packages', props: { flash: { status: null }, errors: {} } }),
    useForm: (initial: Record<string, unknown>) => {
        // eslint-disable-next-line react-hooks/rules-of-hooks
        const [data, setAll] = useState(initial);
        return {
            data,
            setData: (k: string, v: unknown) => setAll((d) => ({ ...d, [k]: v })),
            transform: () => undefined,
            post: (url: string) => post(url, data),
            put: vi.fn(),
            processing: false,
            errors: {},
        };
    },
}));

import Packages from './packages';

describe('Package service levels (Sprint 15C.2)', () => {
    it('chooses who does the work and the jobs, then saves them with the package', () => {
        render(<Packages packages={[]} missingTemplates={0} signupUrl="https://g.example/register" storefrontUrl="https://g.example" />);
        fireEvent.click(screen.getByRole('button', { name: 'Add a package or add-on' }));

        expect(screen.getByRole('radio', { name: 'Agent-assisted' })).toBeChecked();
        fireEvent.click(screen.getByRole('checkbox', { name: 'Host open homes' }));
        fireEvent.click(screen.getByRole('checkbox', { name: 'Negotiate offers' }));
        fireEvent.click(screen.getByRole('button', { name: 'Add' }));
        expect(post).toHaveBeenLastCalledWith(
            '/agency/packages',
            expect.objectContaining({ service_level: 'assisted', agent_jobs: ['open_homes', 'negotiate'] }),
        );

        fireEvent.click(screen.getByRole('radio', { name: 'Agent sells it' }));
        expect(screen.getByText('Your agent does every job, from the appraisal to settlement.')).toBeInTheDocument();
        expect(screen.queryByRole('checkbox', { name: 'Host open homes' })).not.toBeInTheDocument();
    });
});
