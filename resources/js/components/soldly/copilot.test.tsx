import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return { Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a> };
});

import { CopilotPanel, DraftReplyButton, FollowUps, MorningBriefCard, NotesCapture } from './copilot';

type Call = { url: string; init: RequestInit };
let calls: Call[] = [];
let replies: Record<string, unknown>[] = [];

const result = (over: Record<string, unknown> = {}) => ({
    id: 7,
    feature: 'draft',
    status: 'done',
    answer: 'Hi Bella, the next open home is Saturday at 10am.',
    sources: [{ type: 'listing', label: '12 Smith Street, Manly', href: '/agent/listings/abc/edit' }],
    json: null,
    top: null,
    appointments: null,
    figures_replaced: 0,
    counted: true,
    ...over,
});

beforeEach(() => {
    calls = [];
    replies = [];
    vi.stubGlobal(
        'fetch',
        vi.fn(async (url: string, init: RequestInit) => {
            calls.push({ url, init });
            const body = replies.shift() ?? {};
            return { ok: !('__fail' in body), status: '__fail' in body ? 422 : 200, json: async () => body } as Response;
        }),
    );
});
afterEach(() => vi.unstubAllGlobals());

describe('copilot', () => {
    it('drafts a reply, shows its sources and puts it in the reply box only when the agent chooses', async () => {
        const onDraft = vi.fn();
        replies.push({ request: result({ figures_replaced: 1 }) });
        render(<DraftReplyButton area="agent" conversationId={12} onDraft={onDraft} />);
        fireEvent.click(screen.getByRole('button', { name: 'Draft a reply' }));

        expect(await screen.findByText(/Written from:/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: '12 Smith Street, Manly' })).toHaveAttribute('href', '/agent/listings/abc/edit');
        expect(screen.getByText(/didn’t match SoldSolo’s records/)).toBeInTheDocument();
        expect(calls[0].url).toBe('/agent/copilot/draft/12');
        expect(onDraft).not.toHaveBeenCalled();

        fireEvent.change(screen.getByLabelText(/Draft: check it/), { target: { value: 'Edited reply' } });
        fireEvent.click(screen.getByRole('button', { name: 'Use this draft' }));
        expect(onDraft).toHaveBeenCalledWith('Edited reply');
        await waitFor(() => expect(calls[1].url).toBe('/agent/copilot/requests/7/outcome'));
        expect(JSON.parse(String(calls[1].init.body))).toEqual({ outcome: 'edited' });
    });

    it('shows the allowance message when the agent has run out', async () => {
        replies.push({ __fail: true, errors: { copilot: ['You’ve used your 100 copilot requests this month.'] } });
        render(<DraftReplyButton area="agent" conversationId={12} onDraft={vi.fn()} />);
        fireEvent.click(screen.getByRole('button', { name: 'Draft a reply' }));
        expect(await screen.findByRole('alert')).toHaveTextContent('You’ve used your 100 copilot requests this month.');
    });

    it('lists follow-ups with call and text links holding the draft', async () => {
        replies.push({
            request: result({ feature: 'follow_ups', answer: '[]' }),
            people: [
                {
                    name: 'Hal Hot',
                    reason: 'rated hot, asked about price',
                    phone: '0412 345 678',
                    email: null,
                    href: '/agency/contacts/3',
                    draft: 'Hi Hal, thanks for coming.',
                },
            ],
        });
        render(<FollowUps area="agent" inspectionId={5} />);
        fireEvent.click(screen.getByRole('button', { name: 'Suggest follow-ups' }));
        expect(await screen.findByText('Hal Hot')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Call' })).toHaveAttribute('href', 'tel:0412345678');
        expect(screen.getByRole('link', { name: 'Text this' }).getAttribute('href')).toContain(encodeURIComponent('Hi Hal, thanks for coming.'));
    });

    it('saves only the note items the agent ticks', async () => {
        replies.push({
            request: result({
                feature: 'notes',
                answer: null,
                json: {
                    note: 'Met Kim and Lee.',
                    tasks: [
                        { title: 'Send the appraisal', due: '2026-12-15' },
                        { title: 'Call back', due: null },
                    ],
                    stage: 'appraised',
                    next_action: null,
                },
            }),
        });
        replies.push({ saved: ['note', 'task'] });
        render(<NotesCapture area="agent" dealId={9} voice={false} stages={{ appraised: 'Appraised' }} />);
        fireEvent.change(screen.getByLabelText('Your notes'), { target: { value: 'met kim lee' } });
        fireEvent.click(screen.getByRole('button', { name: 'Tidy my notes' }));

        expect(await screen.findByText('Send the appraisal (due 2026-12-15)')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /voice note/ })).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('checkbox', { name: /Call back/ }));
        expect(screen.getByRole('checkbox', { name: /Move to:\s*Appraised/ })).not.toBeChecked();
        fireEvent.click(screen.getByRole('button', { name: 'Save what’s ticked' }));

        await screen.findByText(/Saved\./);
        expect(JSON.parse(String(calls[1].init.body))).toEqual({ note: true, tasks: [0], stage: false, next_action: false });
    });

    it('shows the morning brief with its top items and appointments', async () => {
        replies.push({
            request: result({
                feature: 'brief',
                answer: 'Your day: 1 appointments, 0 overdue tasks.',
                top: [{ title: 'Reply to Bella', why: 'Waiting 3 hours', href: '/agent/inbox/4', label: 'Reply' }],
                appointments: [{ at: '2026-12-14T00:00:00Z', kind: 'Open home', title: '12 Smith Street', brief: '3 booked.' }],
            }),
        });
        render(<MorningBriefCard area="agent" />);
        fireEvent.click(screen.getByRole('button', { name: 'Show my brief' }));
        expect(await screen.findByRole('link', { name: 'Reply to Bella' })).toHaveAttribute('href', '/agent/inbox/4');
        expect(screen.getByText(/Open home: 12 Smith Street/)).toBeInTheDocument();
        expect(screen.getByText('3 booked.')).toBeInTheDocument();
    });

    it('runs a plain-language search from the panel and offers to save it', async () => {
        replies.push({
            available: true,
            voice: false,
            usage: { allowance: 100, used: 3, left: 97, topup_left: 0, mine: 3 },
            searches: [],
            examples: ['Which buyers are waiting for a reply?'],
        });
        replies.push({
            request: result({ feature: 'search' }),
            results: [{ label: 'Bella Buyer', detail: 'Inspected 12 Smith Street', href: '/agency/contacts/2' }],
            query: { type: 'inspected_no_offer' },
            description: 'Buyers who inspected but haven’t made an offer',
        });
        replies.push({ search: { id: 4, name: 'Buyers who inspected but haven’t made an offer' } });
        render(<CopilotPanel area="agent" />);
        fireEvent.click(screen.getByRole('button', { name: 'Copilot' }));
        expect(await screen.findByText(/97 AI credits left this month \(you’ve used 3\)/)).toBeInTheDocument();

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: 'Which buyers are waiting for a reply?' }));
        });
        expect(await screen.findByRole('link', { name: 'Bella Buyer' })).toBeInTheDocument();
        expect(JSON.parse(String(calls[1].init.body)).question).toBe('Which buyers are waiting for a reply?');
        fireEvent.click(screen.getByRole('button', { name: 'Save this search' }));
        expect(await screen.findByRole('button', { name: 'Delete saved search Buyers who inspected but haven’t made an offer' })).toBeInTheDocument();
    });
});
