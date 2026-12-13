import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const routerPut = vi.fn();
const routerPost = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { put: (...a: unknown[]) => routerPut(...a), post: (...a: unknown[]) => routerPost(...a) },
    usePage: () => ({ props: { flash: {} } }),
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import { moved, NewsletterEditor, type NewsletterEditorProps } from './newsletter-editor';
import { ReportLine } from './newsletters-list';

const props: NewsletterEditorProps = {
    newsletter: {
        id: 4,
        kind: 'one_off',
        subject: 'New on the market',
        blocks: [
            { type: 'heading', text: 'New on the market' },
            { type: 'text', text: 'Hi {first_name}' },
        ],
        audience: { groups: ['buyer'], tag: null, everyone: false },
        status: 'draft',
        editable: true,
        scheduled_at: null,
        sent_at: null,
    },
    audience_count: 12,
    groups: { buyer: 'Buyers', vendor: 'Vendors' },
    listings: [{ id: 9, label: '12 Bay St, Geelong' }],
    preview: '<p>preview</p>',
    report: null,
    can_manage: false,
};

describe('Newsletter editor', () => {
    it('moves blocks', () => {
        expect(moved(['a', 'b', 'c'], 0, 2)).toEqual(['b', 'c', 'a']);
        expect(moved(['a', 'b', 'c'], 2, 0)).toEqual(['c', 'a', 'b']);
    });

    it('reorders, adds homes and saves before sending', () => {
        render(<NewsletterEditor area="agent" {...props} />);
        expect(screen.getByText('12 people who agreed to marketing email.')).toBeTruthy();
        expect(screen.queryByText('Send to the whole agency’s contacts, not just mine')).toBeNull(); // principals only
        fireEvent.click(screen.getByRole('button', { name: 'Move Text block up' }));
        fireEvent.click(screen.getByRole('button', { name: 'Homes' }));
        fireEvent.click(screen.getByLabelText('12 Bay St, Geelong'));
        fireEvent.click(screen.getByRole('button', { name: 'Send now' }));
        const [url, data] = routerPut.mock.calls.at(-1) ?? [];
        expect(url).toBe('/agent/newsletters/4');
        expect((data as { blocks: { type: string }[] }).blocks.map((b) => b.type)).toEqual(['text', 'heading', 'listings']);
        expect((data as { blocks: { ids?: number[] }[] }).blocks[2].ids).toEqual([9]);
        (routerPut.mock.calls.at(-1)?.[2] as { onSuccess: () => void }).onSuccess();
        expect(routerPost).toHaveBeenCalledWith('/agent/newsletters/4/send', {}, expect.anything());
    });

    it('reports a send in plain words', () => {
        render(<ReportLine report={{ sent: 40, delivered: 40, opened: 20, clicked: 5, unsubscribed: 1, bounced: 0, complaints: 0 }} />);
        expect(screen.getByText('40 people · opened 50% · clicked 13% · 1 unsubscribed · 0 bounced · 0 complaints')).toBeTruthy();
    });
});
