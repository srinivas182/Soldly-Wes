import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/components/soldly/turnstile', () => ({ Turnstile: () => null }));

import { BotWidget } from './bot-widget';

const reply = (json: unknown, ok = true, status = 200) => Promise.resolve({ ok, status, json: () => Promise.resolve(json) } as Response);

describe('Ask Soldly widget (Sprint 39.2)', () => {
    afterEach(() => vi.restoreAllMocks());

    it('answers, offers buttons, and books a demo only with consent', async () => {
        const fetchMock = vi
            .spyOn(globalThis, 'fetch')
            .mockImplementationOnce(() => reply({ id: 'c1', name: 'Ask Soldly', messages: [{ role: 'bot', text: 'Hi, I’m an AI assistant.' }] }))
            .mockImplementationOnce(() => reply({ reply: 'Starter is $50 + GST a month.', actions: ['BOOK_DEMO'] }))
            .mockImplementationOnce(() =>
                reply({ days: [{ date: '2027-06-07', label: 'Monday 7 June', slots: [{ start: '2027-06-07T02:00:00Z', label: '12:00pm' }] }] }),
            )
            .mockImplementationOnce(() => reply({ reply: 'Your demo is booked for Monday 7 June, 12:00pm Sydney time.' }))
            .mockImplementationOnce(() => reply({ reply: 'Happy to help with that.', actions: ['TALK_TO_PERSON'] }));

        render(<BotWidget base="/ask" name="Ask Soldly" askAgency />);
        fireEvent.click(screen.getByRole('button', { name: 'Ask Soldly' }));
        fireEvent.change(screen.getByLabelText('Your question'), { target: { value: 'How much is Starter?' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));

        expect(await screen.findByText('Starter is $50 + GST a month.')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Book a demo' }));
        fireEvent.change(await screen.findByRole('combobox'), { target: { value: '2027-06-07T02:00:00Z' } });
        fireEvent.change(screen.getByLabelText('Your name'), { target: { value: 'Pat' } });
        fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'pat@x.test' } });
        fireEvent.click(screen.getByRole('checkbox'));
        fireEvent.click(screen.getByRole('button', { name: 'Book it' }));

        expect(await screen.findByText('Your demo is booked for Monday 7 June, 12:00pm Sydney time.')).toBeInTheDocument();
        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(4));
        const booked = JSON.parse(String((fetchMock.mock.calls[3][1] as RequestInit).body));
        expect(fetchMock.mock.calls[3][0]).toBe('/ask/c1/demo');
        expect(booked).toMatchObject({ name: 'Pat', email: 'pat@x.test', consent: true, starts_at: '2027-06-07T02:00:00Z' });

        // Sprint 61.1 (QA v13): the next form says it is reusing Pat's details, and they can be cleared.
        fireEvent.change(screen.getByLabelText('Your question'), { target: { value: 'I want to make an enquiry' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));
        fireEvent.click(await screen.findByRole('button', { name: 'Talk to a person' }));
        expect(await screen.findByText(/Using the details you gave before \(Pat\)/)).toBeInTheDocument();
        expect(screen.getByRole('checkbox')).not.toBeChecked();
        fireEvent.click(screen.getByRole('button', { name: 'Not you? Clear' }));
        expect(screen.getByLabelText('Your name')).toHaveValue('');
        expect(screen.queryByText(/Using the details you gave before/)).toBeNull();
    });
});
