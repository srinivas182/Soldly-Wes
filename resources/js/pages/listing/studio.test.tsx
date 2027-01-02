import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { post: vi.fn() },
    usePage: () => ({ url: '/seller', props: { auth: { user: { name: 'Kate', email: 'kate@example.com' } }, currentAgency: null, areas: [] } }),
}));

import { type AiState, AiWriter } from '@/components/soldly/ai-writer';
import { ListingScorePanel } from '@/components/soldly/listing-score';
import { type MediaItem, MediaManager } from '@/components/soldly/media-manager';

import Studio, { type StudioListing } from './studio';

const listing: StudioListing = {
    id: 'l1',
    address: '12 Harbour St, Manly NSW 2095',
    category: 'residential',
    listing_type: 'sale',
    status: 'draft',
    status_label: 'Draft',
    state: 'NSW',
    sections: [
        {
            key: 'property',
            title: 'Property',
            fields: [
                {
                    key: 'property_type',
                    label: 'Property type',
                    type: 'select',
                    groups: { residential: { house: 'House', unit: 'Unit' } },
                    required: true,
                },
                { key: 'bedrooms', label: 'Bedrooms', type: 'number', required: true },
            ],
        },
        {
            key: 'features',
            title: 'Features',
            fields: [
                {
                    key: 'features',
                    label: 'What the property has',
                    type: 'features',
                    groups: { indoor: { dishwasher: 'Dishwasher', study: 'Study' } },
                },
            ],
        },
        { key: 'words', title: 'Headline and description', fields: [{ key: 'headline', label: 'Headline', type: 'text', required: true }] },
    ],
    values: { property_type: 'house', bedrooms: 3, features: ['study'], headline: null },
    price_display: null,
    warnings: [],
    missing: 'Missing: headline, description',
    photos: 2,
    has_package: true,
};

const limits = { max_photos: 50, max_floor_plans: 5, max_documents: 10, max_upload_kb: 20480 };

describe('Listing Studio', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        globalThis.fetch = vi.fn().mockResolvedValue({
            ok: true,
            status: 200,
            json: async () => ({ listing: { ...listing, values: { ...listing.values, bedrooms: 4 } } }),
        });
    });
    afterEach(() => vi.useRealTimers());

    it('saves typed changes after a pause, in one request', async () => {
        render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={listing}
                canEdit
                lockReason={null}
                media={[]}
                mediaLimits={limits}
                docKinds={{ disclosure: 'Disclosure document' }}
            />,
        );
        // Sprint 71.9: the Studio opens on Property again; photos come just before the headline.

        const bedrooms = screen.getByLabelText(/Bedrooms/);
        fireEvent.change(bedrooms, { target: { value: '4' } });
        expect(globalThis.fetch).not.toHaveBeenCalled();

        await act(async () => {
            vi.advanceTimersByTime(800);
        });
        expect(globalThis.fetch).toHaveBeenCalledTimes(1);
        const [url, init] = vi.mocked(globalThis.fetch).mock.calls[0];
        expect(url).toBe('/seller/listings/l1');
        expect(init?.method).toBe('PATCH');
        expect(JSON.parse(String(init?.body))).toEqual({ bedrooms: 4 });
    });

    it('opens a new seller listing on page 1 with "Let AI write your listing", which goes to the photos or can be skipped (QA, 2 Jan 2027)', () => {
        const ai = { available: true, used: 0, limit: 30, suggestions: [], assisted: {}, tones: { warm: 'Warm' }, changes: {} };
        const fresh = {
            ...listing,
            photos: 0,
            values: { ...listing.values, headline: null, description: null },
            sections: [...listing.sections.slice(0, 2), listing.sections[2]],
            ai,
        } as StudioListing;
        const { unmount } = render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={fresh}
                canEdit
                lockReason={null}
                media={[]}
                mediaLimits={limits}
                docKinds={{}}
            />,
        );
        expect(screen.getByRole('heading', { name: 'Property', level: 2 })).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: /Let AI write your listing/ })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Add photos/ }));
        expect(screen.getByRole('heading', { name: 'Photos and documents', level: 2 })).toBeInTheDocument();
        unmount();

        window.localStorage.clear();
        render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={fresh}
                canEdit
                lockReason={null}
                media={[]}
                mediaLimits={limits}
                docKinds={{}}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: /Skip this/ }));
        expect(screen.queryByRole('heading', { name: /Let AI write your listing/ })).toBeNull();
        expect(window.localStorage.getItem('ai-start-skipped:l1')).toBe('1');
        window.localStorage.clear();
    });

    it('says the page is out of date, not "check the highlighted fields", when the sign-in has expired (OVER-02)', async () => {
        globalThis.fetch = vi.fn().mockResolvedValue({ ok: false, status: 419, json: async () => ({ message: 'Page Expired' }) });
        render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={listing}
                canEdit
                lockReason={null}
                media={[]}
                mediaLimits={limits}
                docKinds={{ disclosure: 'Disclosure document' }}
            />,
        );
        // Sprint 71.9: the Studio opens on Property again; photos come just before the headline.

        fireEvent.change(screen.getByLabelText(/Bedrooms/), { target: { value: '4' } });
        await act(async () => {
            vi.advanceTimersByTime(800);
        });

        expect(screen.getByText(/This page is out of date. Refresh the page to keep saving./)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Refresh' })).toBeInTheDocument();
        expect(screen.queryByText(/Check the highlighted fields/)).toBeNull();
    });

    it('puts Photos and documents just before Headline and description (Sprint 71.9, Parul set 3)', () => {
        render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={listing}
                canEdit
                lockReason={null}
                media={[]}
                mediaLimits={limits}
                docKinds={{ disclosure: 'Disclosure document' }}
            />,
        );
        expect(screen.getByText(/Step 1 of/)).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Property' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Next: Features/ }));
        expect(screen.getByRole('button', { name: /Next: Photos and documents/ })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Next: Photos and documents/ }));
        expect(screen.getByRole('button', { name: /Next: Headline and description/ })).toBeInTheDocument();
    });

    it('moves through the steps and ends with what is still missing', () => {
        render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={listing}
                canEdit
                lockReason={null}
                media={[]}
                mediaLimits={limits}
                docKinds={{ disclosure: 'Disclosure document' }}
            />,
        );
        // Sprint 71.9: the Studio opens on Property again; photos come just before the headline.

        expect(screen.getByRole('heading', { name: 'Property' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Next: Features/ }));
        expect(screen.getByRole('checkbox', { name: 'Study' })).toBeChecked();
        fireEvent.click(screen.getByRole('button', { name: /Review/ }));
        expect(screen.getByText(/Everything buyers need is in/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Submit for approval' })).toBeEnabled();
    });

    it('lists what is still needed with Fix, and holds back Submit until it is complete (Sprint 51.2)', () => {
        render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={{
                    ...listing,
                    still_needed: [
                        { key: 'details.headline', label: 'Headline', fix: 'Write a headline buyers see first.', step: 'words' },
                        {
                            key: 'floor_plan',
                            label: 'Floor plan',
                            fix: 'Add a floor plan. Homes for sale need one; buyers look for it first.',
                            step: 'photos',
                        },
                    ],
                }}
                canEdit
                lockReason={null}
                media={[]}
                mediaLimits={limits}
                docKinds={{ disclosure: 'Disclosure document' }}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: /Review/ }));
        expect(screen.getByText('Still to add before it can be sent for approval')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Submit for approval' })).toBeDisabled();
        fireEvent.click(screen.getByRole('button', { name: 'Fix: Floor plan' }));
        expect(screen.getByRole('heading', { name: 'Photos and documents' })).toBeInTheDocument();
    });

    it('lets a seller change a live listing but keeps the property type as approved (Sprint 26.4)', () => {
        render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={{ ...listing, status: 'active', status_label: 'For sale' }}
                canEdit
                lockReason={null}
                fixedFields={['property_type']}
                media={[]}
                mediaLimits={limits}
                docKinds={{}}
            />,
        );
        // Sprint 71.9: the Studio opens on Property again; photos come just before the headline.

        expect(screen.getByText(/Your listing is live. Changes save as you go/)).toBeInTheDocument();
        expect(screen.getByLabelText(/Property type/)).toBeDisabled();
        expect(screen.getByText('Fixed once your listing is live. Contact us if it is wrong.')).toBeInTheDocument();
        expect(screen.getByLabelText(/Bedrooms/)).toBeEnabled();
    });

    it('locks the form while the listing waits for approval', () => {
        render(
            <Studio
                area="seller"
                base="/seller/listings/l1"
                listing={{ ...listing, status: 'pending_approval' }}
                canEdit={false}
                lockReason="Your listing is waiting for approval."
                media={[]}
                mediaLimits={limits}
                docKinds={{}}
            />,
        );
        // Sprint 71.9: the Studio opens on Property again; photos come just before the headline.

        expect(screen.getByText('Your listing is waiting for approval.')).toBeInTheDocument();
        expect(screen.queryByText(/Changes save as you go/)).not.toBeInTheDocument(); // Sprint 26.5
        expect(screen.getByLabelText(/Bedrooms/)).toBeDisabled();
    });
});

describe('Photos and documents', () => {
    const photo = (id: number, position: number, extra: Partial<MediaItem> = {}): MediaItem => ({
        id,
        type: 'photo',
        position,
        url: `/m/${id}.jpg`,
        thumb: `/m/${id}-t.jpg`,
        caption: null,
        is_hero: position === 1,
        is_digitally_altered: false,
        checks: [],
        width: 2000,
        height: 1500,
        name: `p${id}.jpg`,
        visibility: null,
        doc_kind: null,
        ...extra,
    });

    beforeEach(() => {
        globalThis.fetch = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({ media: [], listing }) });
    });

    it('shows the cover, photo checks, and reorders with buttons', async () => {
        const onChange = vi.fn();
        render(
            <MediaManager
                base="/seller/listings/l1"
                media={[photo(1, 1), photo(2, 2, { checks: [{ key: 'dark', message: 'Very dark.' }], is_digitally_altered: true })]}
                limits={limits}
                docKinds={{ disclosure: 'Disclosure document' }}
                state="VIC"
                disabled={false}
                onChange={onChange}
            />,
        );

        expect(screen.getByText('Photos (2 of 50)')).toBeInTheDocument();
        expect(screen.getByText('Cover')).toBeInTheDocument();
        expect(screen.getByText('Very dark.')).toBeInTheDocument();
        expect(screen.getByText('Digitally altered')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Legal and documents' })).toHaveAttribute('href', '/seller/listings/l1/legal');

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: 'Make photo 2 the cover' }));
        });
        const [url, init] = vi.mocked(globalThis.fetch).mock.calls[0];
        expect(url).toBe('/seller/listings/l1/media/order');
        expect(JSON.parse(String(init?.body))).toEqual({ type: 'photo', ids: [2, 1] });
        expect(onChange).toHaveBeenCalled();
    });

    it('coaches the photos: rooms, the shot list, the suggested cover and the recommended order', async () => {
        render(
            <MediaManager
                base="/seller/listings/l1"
                media={[photo(1, 1, { room: 'bedroom', coached: true }), photo(2, 2, { room: 'exterior', coached: true })]}
                limits={limits}
                docKinds={{}}
                state="NSW"
                disabled={false}
                coach={{
                    rooms: { exterior: 'Front of the property', bedroom: 'Bedroom', kitchen: 'Kitchen' },
                    shots: [
                        { room: 'exterior', label: 'Front of the property', done: true },
                        { room: 'kitchen', label: 'Kitchen', done: false },
                    ],
                    missing: ['the kitchen'],
                    recommended: [2, 1],
                    reorder: true,
                    cover: 2,
                    pending: false,
                }}
                onChange={vi.fn()}
            />,
        );

        expect(screen.getByRole('list', { name: 'Photos buyers expect' })).toHaveTextContent('Kitchen: still needed');
        expect(screen.getByText('Buyers expect a photo of the kitchen.')).toBeInTheDocument();
        expect(screen.getByText('Suggested cover')).toBeInTheDocument();
        expect(screen.getByRole('combobox', { name: 'Room shown in photo 2' })).toHaveValue('exterior');

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: 'Use the recommended order' }));
        });
        expect(vi.mocked(globalThis.fetch).mock.calls[0][0]).toBe('/seller/listings/l1/media/recommended-order');

        await act(async () => {
            fireEvent.change(screen.getByRole('combobox', { name: 'Room shown in photo 1' }), { target: { value: 'kitchen' } });
        });
        expect(JSON.parse(String(vi.mocked(globalThis.fetch).mock.calls[1][1]?.body))).toEqual({ room: 'kitchen' });
    });
});

describe('AI writer', () => {
    const ai: AiState = {
        available: true,
        used: 2,
        limit: 30,
        suggestions: [{ id: 7, label: 'stone benchtops', confirmed: null }],
        assisted: {},
        tones: { warm: 'Warm', premium: 'Premium' },
        changes: { shorter: 'Shorter' },
    };

    it('asks the seller to confirm features and offers drafts to use', async () => {
        globalThis.fetch = vi
            .fn()
            .mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({ listing }) })
            .mockResolvedValueOnce({
                ok: true,
                status: 200,
                json: async () => ({ listing, draft: { headlines: ['Sunny home near the beach'], description: 'A bright house.', issues: [] } }),
            });
        const onUse = vi.fn();
        render(<AiWriter base="/seller/listings/l1" ai={ai} photos={3} hasDescription disabled={false} onListing={vi.fn()} onUse={onUse} />);

        expect(screen.getByText('28 of 30 AI requests left')).toBeInTheDocument();
        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: 'Yes, it has stone benchtops' }));
        });
        expect(vi.mocked(globalThis.fetch).mock.calls[0][0]).toBe('/seller/listings/l1/ai/suggestions/7');
        expect(JSON.parse(String(vi.mocked(globalThis.fetch).mock.calls[0][1]?.body))).toEqual({ confirmed: true });

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: /Write it for me/ }));
        });
        fireEvent.click(screen.getByRole('button', { name: 'Use this headline: Sunny home near the beach' }));
        expect(onUse).toHaveBeenCalledWith('headline', 'Sunny home near the beach');
        fireEvent.click(screen.getByRole('button', { name: 'Use this description' }));
        expect(onUse).toHaveBeenCalledWith('description', 'A bright house.');
    });

    it('says when the AI is not switched on', () => {
        render(
            <AiWriter
                base="/x"
                ai={{ ...ai, available: false }}
                photos={0}
                hasDescription={false}
                disabled={false}
                onListing={vi.fn()}
                onUse={vi.fn()}
            />,
        );
        expect(screen.getByText(/The AI writer is being switched on/)).toBeInTheDocument();
    });
});

describe('Listing Score', () => {
    it('shows the score, the next best fix and the breakdown', () => {
        render(
            <ListingScorePanel
                showParts
                result={{
                    score: 62,
                    parts: [
                        { key: 'photos', label: 'Photos', points: 15, max: 25, tip: 'Add 5 more photos' },
                        { key: 'floor_plan', label: 'Floor plan', points: 0, max: 10, tip: 'Add a floor plan' },
                    ],
                    next: { tip: 'Add 5 more photos', gain: 10 },
                }}
            />,
        );

        expect(screen.getByRole('img', { name: 'Listing Score 62 out of 100' })).toBeInTheDocument();
        expect(screen.getByText(/Next: Add 5 more photos/)).toHaveTextContent('+10');
        expect(screen.getByText('15 of 25')).toBeInTheDocument();
    });
});
