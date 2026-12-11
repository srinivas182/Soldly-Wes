import { fireEvent, render, screen, within } from '@testing-library/react';
import { useState } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const sent: { url: string; data: Record<string, unknown> }[] = [];

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post: vi.fn(), delete: vi.fn(), reload: vi.fn() },
    usePage: () => ({ props: { flash: { status: null }, auth: { user: null }, areas: [], currentAgency: null } }),
    useForm: <T extends Record<string, unknown>>(initial: T) => {
        const [data, setAll] = useState(initial);
        let transform: (d: T) => Record<string, unknown> = (d) => d;
        return {
            data,
            setData: (key: keyof T | ((d: T) => T), value?: unknown) => setAll((d) => (typeof key === 'function' ? key(d) : { ...d, [key]: value })),
            transform: (fn: (d: T) => Record<string, unknown>) => (transform = fn),
            put: (url: string) => sent.push({ url, data: transform(data) }),
            post: (url: string) => sent.push({ url, data: transform(data) }),
            processing: false,
            errors: {},
        };
    },
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        disconnect() {}
    },
);

import WebsiteEdit from './edit';

const types = {
    hero: {
        label: 'Hero',
        description: 'Big headline.',
        fields: { heading: { type: 'text', label: 'Headline', max: 120, required: true } },
        defaults: { heading: 'New hero' },
    },
    faq: {
        label: 'Questions',
        description: 'Questions and answers.',
        fields: {
            heading: { type: 'text', label: 'Heading', max: 120 },
            items: {
                type: 'items',
                label: 'Questions',
                max_items: 20,
                fields: { question: { type: 'text', label: 'Question' }, answer: { type: 'textarea', label: 'Answer' } },
            },
        },
        defaults: { heading: 'Common questions', items: [] },
    },
};

const props = {
    base: '/admin/website',
    shell: 'admin' as const,
    site: { key: 'platform', label: 'SoldSolo', url: 'https://soldsolo.com.au' },
    page: {
        id: 7,
        title: 'Home',
        slug: '',
        path: '/',
        home: true,
        in_menu: false,
        sections: [{ id: 'aaaa000001', type: 'hero', hidden: false, data: { heading: 'Sell smarter' } }],
        seo: { title: '', description: '' },
        status: 'live' as const,
        published_at: null,
    },
    types,
    versions: [],
};

beforeEach(() => {
    sent.length = 0;
});

describe('Website builder editor', () => {
    it('edits a section, adds one, reorders and saves the draft', () => {
        render(<WebsiteEdit {...(props as unknown as React.ComponentProps<typeof WebsiteEdit>)} />);

        fireEvent.change(screen.getByLabelText(/Headline/), { target: { value: 'Sell your way' } });
        expect(screen.getByText('Not saved yet')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Add' }));
        fireEvent.click(within(screen.getByRole('list', { name: 'Choose a section to add' })).getByRole('button', { name: /Questions/ }));
        fireEvent.click(screen.getByRole('button', { name: /Add\s*to Questions/ }));
        fireEvent.change(screen.getByLabelText('Question'), { target: { value: 'Any fees?' } });

        fireEvent.click(screen.getAllByRole('button', { name: 'Move up' })[1]);
        fireEvent.click(screen.getByRole('button', { name: 'Save draft' }));

        const data = sent[0].data as { sections: { type: string; data: Record<string, unknown> }[]; publish: boolean };
        expect(sent[0].url).toBe('/admin/website/pages/7');
        expect(data.publish).toBe(false);
        expect(data.sections.map((s) => s.type)).toEqual(['faq', 'hero']);
        expect(data.sections[1].data.heading).toBe('Sell your way');
        expect((data.sections[0].data.items as { question: string }[])[0].question).toBe('Any fees?');
    });

    it('hides a section and publishes', () => {
        render(<WebsiteEdit {...(props as unknown as React.ComponentProps<typeof WebsiteEdit>)} />);

        fireEvent.click(screen.getByRole('button', { name: 'Hide this section' }));
        expect(screen.getByText(/visitors won't see this section/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));

        expect(sent[0].data).toMatchObject({ publish: true, sections: [{ id: 'aaaa000001', hidden: true }] });
    });

    it('previews the saved draft on desktop or phone', () => {
        render(<WebsiteEdit {...(props as unknown as React.ComponentProps<typeof WebsiteEdit>)} />);

        expect(screen.getByTitle('Page preview')).toHaveAttribute('src', '/admin/website/pages/7/preview');
        fireEvent.click(screen.getByRole('button', { name: 'Phone' }));
        expect(screen.getByRole('button', { name: 'Phone' })).toHaveAttribute('aria-pressed', 'true');
    });
});
