import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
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
        expect(screen.getByText('Changes not saved yet')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Add' }));
        fireEvent.click(within(screen.getByRole('region', { name: 'Section library' })).getByRole('button', { name: /Questions/ }));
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

    it('undoes and redoes, adds a section in place, hides one on phones and opens what was clicked in the preview (Sprint 30.5)', () => {
        render(<WebsiteEdit {...(props as unknown as React.ComponentProps<typeof WebsiteEdit>)} />);

        fireEvent.change(screen.getByLabelText(/Headline/), { target: { value: 'Changed' } });
        expect(screen.getByLabelText(/Headline/)).toHaveValue('Changed');
        fireEvent.click(screen.getByRole('button', { name: 'Undo (Ctrl+Z)' }));
        expect(screen.getByLabelText(/Headline/)).not.toHaveValue('Changed');
        fireEvent.click(screen.getByRole('button', { name: 'Redo (Ctrl+Shift+Z)' }));
        expect(screen.getByLabelText(/Headline/)).toHaveValue('Changed');
        fireEvent.keyDown(window, { key: 'z', ctrlKey: true });
        expect(screen.getByLabelText(/Headline/)).not.toHaveValue('Changed');

        // "Add a section after Hero" opens the library at that place, grouped with sketches.
        fireEvent.click(screen.getByRole('button', { name: /Add a section after/ }));
        const library = screen.getByRole('region', { name: 'Section library' });
        expect(within(library).getByRole('heading', { name: 'Text and media' })).toBeInTheDocument();
        fireEvent.click(within(library).getByRole('button', { name: /Questions/ }));
        expect(screen.getAllByRole('button', { name: /Move up/ })).toHaveLength(2);

        fireEvent.click(screen.getByRole('button', { name: 'Hide on phones' }));
        expect(screen.getByText(/Not shown on phones/)).toBeInTheDocument();

        // A click on the hero's headline in the preview opens the hero and its headline.
        const heroId = (props.page.sections[0] as { id: string }).id;
        act(() => {
            window.dispatchEvent(
                new MessageEvent('message', {
                    origin: window.location.origin,
                    data: { source: 'soldly-builder', section: heroId, field: 'heading' },
                }),
            );
        });
        expect(screen.getByRole('region', { name: 'Edit section' })).toHaveTextContent('Hero');
    });

    it('saves the draft by itself a few seconds after a change', () => {
        vi.useFakeTimers();
        try {
            render(<WebsiteEdit {...(props as unknown as React.ComponentProps<typeof WebsiteEdit>)} />);
            fireEvent.change(screen.getByLabelText(/Headline/), { target: { value: 'Autosaved' } });
            expect(sent).toHaveLength(0);
            act(() => {
                vi.advanceTimersByTime(3100);
            });
            expect(sent).toHaveLength(1);
            expect((sent[0].data as { publish: boolean }).publish).toBe(false);
        } finally {
            vi.useRealTimers();
        }
    });

    it('hides a section and publishes once the page check passes', async () => {
        const fetchMock = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ findings: [], used: 0 }) });
        vi.stubGlobal('fetch', fetchMock);
        render(<WebsiteEdit {...(props as unknown as React.ComponentProps<typeof WebsiteEdit>)} />);

        fireEvent.click(screen.getByRole('button', { name: 'Hide this section' }));
        expect(screen.getByText(/visitors won't see this section/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));

        await waitFor(() => expect(sent).toHaveLength(1));
        expect(fetchMock.mock.calls[0][0]).toBe('/admin/website/pages/7/review');
        expect(sent[0].data).toMatchObject({ publish: true, sections: [{ id: 'aaaa000001', hidden: true }] });
        vi.unstubAllGlobals();
    });

    it('stops publishing for a legal item and offers fixes and an AI draft (Sprint 30.6)', async () => {
        const fetchMock = vi
            .fn()
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    used: 0,
                    findings: [
                        {
                            id: 'legal-licence',
                            severity: 'block',
                            section: null,
                            field: null,
                            message: 'Add your licence number.',
                            found: null,
                            suggestion: null,
                        },
                        {
                            id: 'ai-1',
                            severity: 'advice',
                            section: 'aaaa000001',
                            field: 'heading',
                            message: 'Spelling',
                            found: 'Sell smater',
                            suggestion: 'Sell smarter today',
                        },
                    ],
                }),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({ used: 1, sections: [{ id: 'new0000001', type: 'faq', data: { heading: 'From AI' } }] }),
            });
        vi.stubGlobal('fetch', fetchMock);
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(true);
        render(
            <WebsiteEdit
                {...(props as unknown as React.ComponentProps<typeof WebsiteEdit>)}
                ai={{
                    available: true,
                    used: 0,
                    allowance: 40,
                    pageTypes: { home: 'Home page', about: 'About us' },
                    rewrites: { shorter: 'Shorter' },
                }}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Publish' }));
        expect(await screen.findByText('Add your licence number.')).toBeInTheDocument();
        expect(sent).toHaveLength(0);
        expect(screen.queryByRole('button', { name: 'Publish anyway' })).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Fix it' }));
        expect(screen.getByRole('textbox', { name: /^Headline/ })).toHaveValue('Sell smarter today');

        fireEvent.click(screen.getByRole('button', { name: /Draft with AI/ }));
        fireEvent.click(screen.getByRole('button', { name: /Write the draft/ }));
        await waitFor(() => expect(screen.getByRole('region', { name: 'Edit section' })).toHaveTextContent('Questions'));
        expect(fetchMock.mock.calls[1][0]).toBe('/admin/website/pages/7/ai/draft');
        confirm.mockRestore();
        vi.unstubAllGlobals();
    });

    it('previews the saved draft on desktop or phone', () => {
        render(<WebsiteEdit {...(props as unknown as React.ComponentProps<typeof WebsiteEdit>)} />);

        expect(screen.getByTitle('Page preview')).toHaveAttribute('src', '/admin/website/pages/7/preview');
        fireEvent.click(screen.getByRole('button', { name: 'Phone' }));
        expect(screen.getByRole('button', { name: 'Phone' })).toHaveAttribute('aria-pressed', 'true');
    });
});
