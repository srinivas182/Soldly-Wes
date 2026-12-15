import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();
const put = vi.fn();
const post = vi.fn();
const transform = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
        router: { post: (...a: unknown[]) => routerPost(...a), put: vi.fn(), delete: vi.fn() },
        usePage: () => ({
            url: '/agent/campaigns/7',
            props: {
                auth: { user: { name: 'Sam', email: 'sam@example.com' } },
                currentAgency: { id: 1, name: 'Harbour', role: 'agent' },
                areas: [],
                errors: {},
                flash: { status: null },
            },
        }),
        useForm: <T,>(initial: T) => ({ data: initial, setData: vi.fn(), put, post, transform, processing: false, errors: {} }),
    };
});

import CampaignShow, { type CampaignShowProps } from './show';

const results = {
    reach: 1200,
    clicks: 40,
    emails: 300,
    opened: 120,
    email_clicks: 25,
    unsubscribed: 1,
    texts: 0,
    letterboxes: 0,
    visits: 80,
    leads: 2,
};

const props = (over: Partial<CampaignShowProps['campaign']> = {}, partner = true): CampaignShowProps => ({
    area: 'agent',
    campaign: {
        id: 7,
        moment: 'sold',
        label: 'Just sold',
        status: 'waiting',
        caption: 'Sold in Manly.',
        email_subject: 'Sold in Manly',
        email_intro: null,
        sms_text: null,
        scheduled_at: null,
        sent_at: null,
        link: 'https://harbour.test/estimate?c=abc',
        ...over,
    },
    listing: { address: '12 Harbour St, Manly', status: 'sold', just_sold_consent: null, public_id: 'L1' },
    items: [
        { channel: 'facebook', account: 'Harbour Realty', status: 'pending', error: null, metrics: {} },
        { channel: 'email', account: null, status: 'pending', error: null, metrics: {} },
    ],
    audience: 312,
    results,
    letterbox: {
        partner: partner
            ? { name: 'Northern Beaches Letterbox', minimum: 500, turnaround: 5, postcard: 6500, dl_flyer: 5500, fee_percent: 10 }
            : null,
        orders: [],
        moment: 'sold',
        available: true,
    },
});

describe('campaign page', () => {
    it('lets the agent check the words, approve, record consent and price a letterbox drop', () => {
        render(<CampaignShow {...props()} />);
        expect(screen.getByText(/Nothing goes out until you do/)).toBeInTheDocument();
        expect(screen.getByLabelText('Facebook post')).toHaveValue('Sold in Manly.');
        expect(screen.getByText(/Goes to 312 people who agreed/)).toBeInTheDocument();
        expect(screen.getByText(/pieces show only/)).toBeInTheDocument();
        // 500 postcards: 5 lots of $65, plus 10%.
        expect(screen.getByText('$357.50')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Approve' }));
        expect(transform).toHaveBeenCalled();
        expect(put).toHaveBeenCalledWith('/agent/campaigns/7', expect.anything());

        fireEvent.click(screen.getByLabelText('The vendor agreed to show the address and price'));
        expect(routerPost).toHaveBeenCalledWith('/agent/campaigns/7/consent', { consent: true }, expect.anything());

        fireEvent.click(screen.getByRole('button', { name: 'Cancel campaign' }));
        expect(routerPost).toHaveBeenCalledWith('/agent/campaigns/7/cancel');
    });

    it('shows each post before it goes, lets a post be left out, and sets the send time', () => {
        const preview = {
            channel: 'facebook' as const,
            name: 'Facebook',
            account: 'Harbour Realty',
            text: 'Sold in Manly.',
            shown: 'Sold in Manly.',
            more: false,
            image: '/i.jpg',
            link: null,
            checks: [{ key: 'words', label: 'Words and price rules', ok: true, detail: 'Fine.' }],
            ready: true,
            item_id: 11,
            status: 'pending',
            left_out: false,
        };
        render(<CampaignShow {...props()} previews={[preview]} />);
        expect(screen.getByText('See it before it posts')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Leave the Facebook post out' }));
        expect(routerPost).toHaveBeenCalledWith('/agent/campaigns/7/items/11', { include: false }, expect.anything());
        expect(screen.getByLabelText('Send time')).toHaveValue('');
        expect(screen.getByText('Leave empty to send at your usual time.')).toBeInTheDocument();
    });

    it('shows results once sent and locks the words', () => {
        render(<CampaignShow {...props({ status: 'sent', sent_at: '2027-02-10 10:00:00' }, false)} />);
        expect(screen.getByText(/1,200 reached on social/)).toBeInTheDocument();
        expect(screen.getByText(/2 leads/)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Approve' })).not.toBeInTheDocument();
        expect(screen.getByLabelText('Facebook post')).toBeDisabled();
        expect(screen.getByText(/no letterbox partner in this state/)).toBeInTheDocument();
    });
});
