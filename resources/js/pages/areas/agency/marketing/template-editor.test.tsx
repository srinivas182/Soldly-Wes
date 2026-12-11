import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const put = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: vi.fn(), get: vi.fn(), put: vi.fn(), delete: vi.fn() },
        usePage: () => ({
            url: '/agency/marketing/templates/5',
            props: {
                auth: { user: { name: 'Pat', email: 'pat@example.com' } },
                currentAgency: { id: 1, name: 'Harbour', role: 'principal' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setState] = React.useState(initial);
            return {
                data,
                setData: (key: keyof T | ((d: T) => T), value?: unknown) =>
                    setState((d) => (typeof key === 'function' ? key(d) : { ...d, [key]: value })),
                put: (...args: unknown[]) => put(...args, data),
                processing: false,
                errors: {} as Record<string, string>,
            };
        },
    };
});

import TemplateEditor, { moveSlot, slotRows } from './template-editor';
import TemplatesPage from './templates';

const spec = {
    label: 'Brochure (A4)',
    presets: { classic: 'Classic', photo_led: 'Photo-led' },
    slots: { description: 'Description', photos: 'More photos', features: 'Features' },
    ordered: true,
    colours: { band: 'Footer and labels' },
    text: { cta: 'Scan for every photo' },
};
const brand = {
    name: 'Harbour',
    primary: '#0B3D2E',
    secondary: null,
    accent: '#E07A1F',
    colour: '#0B3D2E',
    text_on: '#ffffff',
    logo_url: null,
    logo_reversed_url: null,
    icon_url: null,
    heading_font: 'inter',
    body_font: 'inter',
    heading_css: 'Inter',
    body_css: 'Inter',
    legal: [],
    disclaimer: null,
    tagline: null,
};

afterEach(() => vi.useRealTimers());

describe('template editor helpers', () => {
    it('lists shown slots in order, then hidden ones, and moves them', () => {
        const rows = slotRows(spec, { preset: 'classic', slots: ['features', 'description'], colours: {}, text: {} });
        expect(rows.map((r) => `${r.key}:${r.on}`)).toEqual(['features:true', 'description:true', 'photos:false']);
        expect(moveSlot(['a', 'b', 'c'], 'c', -1)).toEqual(['a', 'c', 'b']);
        expect(moveSlot(['a', 'b'], 'a', -1)).toEqual(['a', 'b']);
    });
});

describe('template editor', () => {
    it('previews the unsaved layout and saves it', () => {
        vi.useFakeTimers();
        render(
            <TemplateEditor
                template={{
                    id: 5,
                    kind: 'brochure',
                    name: 'My brochure',
                    layout: {
                        preset: 'classic',
                        slots: ['description', 'photos', 'features'],
                        colours: { band: 'primary' },
                        text: { cta: 'Scan for every photo' },
                    },
                    locked: false,
                }}
                spec={spec}
                colours={['primary', 'secondary', 'accent']}
                brand={brand}
                listings={[{ id: '01hzzzzzzzzzzzzzzzzzzzzzzz', label: '12 Harbour St' }]}
                moments={[{ key: 'just_listed', label: 'Just listed' }]}
                sizes={[]}
                canLock={false}
            />,
        );
        fireEvent.click(screen.getByLabelText('More photos'));
        fireEvent.click(screen.getByRole('button', { name: 'Move Features up' }));
        fireEvent.change(screen.getByLabelText('Footer and labels'), { target: { value: 'accent' } });
        expect(screen.getByRole('option', { name: /Second colour \(not set, uses main colour\)/ })).toBeTruthy();
        act(() => {
            vi.advanceTimersByTime(600);
        });
        const frame = screen.getByTitle('Preview of My brochure') as HTMLIFrameElement;
        const layout = JSON.parse(new URL(frame.src, 'http://x').searchParams.get('layout') ?? '{}');
        expect(layout).toMatchObject({ slots: ['features', 'description'], colours: { band: 'accent' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save template' }));
        expect(put).toHaveBeenCalledWith('/agency/marketing/templates/5', expect.anything(), expect.objectContaining({ name: 'My brochure' }));
    });
});

describe('templates page', () => {
    it('shows each kind with its choice and the customise buttons on paid plans only', () => {
        const props = {
            kinds: [{ key: 'brochure', label: 'Brochure (A4)', by_moment: false }],
            moments: [],
            templates: [
                {
                    id: 1,
                    kind: 'brochure',
                    name: 'Classic brochure',
                    owner: 'soldly',
                    style: 'SoldSolo',
                    description: null,
                    built_in: true,
                    locked: false,
                    preset: 'Classic',
                },
            ],
            choices: [{ kind: 'brochure', moment: 'any', template_id: 1, locked: false }],
            office: null,
            offices: [],
            perListing: true,
        };
        const { rerender } = render(<TemplatesPage {...props} editor />);
        expect(screen.getByRole('button', { name: /Customise/ })).toBeTruthy();
        rerender(<TemplatesPage {...props} editor={false} />);
        expect(screen.queryByRole('button', { name: /Customise/ })).toBeNull();
        expect(screen.getByText(/part of the Pro and Network plans/)).toBeTruthy();
    });
});
