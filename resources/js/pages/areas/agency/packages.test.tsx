import { render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';

import { DEFAULT_RULES, PackageForm } from './packages';

// A small stand-in for Inertia's useForm: data, setData and the calls the form makes.
vi.mock('@inertiajs/react', () => ({
    Link: ({ children }: { children: React.ReactNode }) => <a>{children}</a>,
    router: { post: vi.fn() },
    usePage: () => ({ props: { errors: {}, flash: {} } }),
    useForm: (initial: Record<string, unknown>) => {
        const [data, setAll] = useState(initial);
        return {
            data,
            errors: {},
            processing: false,
            setData: (key: string, value: unknown) => setAll((d) => ({ ...d, [key]: value })),
            transform: () => undefined,
            post: vi.fn(),
            put: vi.fn(),
        };
    },
}));

describe('Package form layout (PACK-01, QA round 2)', () => {
    it('sizes its columns by its own width, not the window width', () => {
        const { container } = render(<PackageForm initial={null} onDone={() => undefined} rules={DEFAULT_RULES} />);
        const outer = container.firstElementChild as HTMLElement;
        expect(outer.className).toContain('@container');
        const grid = outer.firstElementChild as HTMLElement;
        expect(grid.className).toContain('@3xl:grid-cols-[1fr_18rem]');
        expect(grid.className).not.toMatch(/(^|\s)lg:grid-cols/);
        expect(screen.getByLabelText('Preview for sellers').className).toContain('@3xl:sticky');
    });
});
