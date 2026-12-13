import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();
const routerPut = vi.fn();

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    router: { post: (...a: unknown[]) => routerPost(...a), put: (...a: unknown[]) => routerPut(...a), delete: vi.fn() },
    usePage: () => ({ props: { flash: {} } }),
}));
vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import { describeStep, type PlanRow, PlansManager } from './plans-manager';

const plan: PlanRow = {
    id: 7,
    name: 'New buyer enquiry',
    trigger: 'enquiry',
    trigger_label: 'Someone enquires about a listing',
    steps: [
        { type: 'email', subject: 'Thanks for asking about {property}', body: 'Hi {first_name}' },
        { type: 'wait', days: 3 },
        { type: 'task', title: 'Call {first_name}' },
    ],
    active: true,
    approved: false,
    ready_made: true,
    owner: null,
    can_edit: true,
    on_plan: 0,
    sent_30: 0,
    preview: [{ id: 3, name: 'Bea Buyer', why: 'Enquired recently' }],
};

describe('Follow-up plans', () => {
    it('describes steps in plain words', () => {
        expect(describeStep({ type: 'wait', days: 1 })).toBe('Wait 1 day');
        expect(describeStep({ type: 'sms', body: 'Hi', marketing: true })).toBe('Text: Hi (marketing)');
    });

    it('lets a principal read the wording, see who it reaches and approve it', () => {
        render(<PlansManager area="agency" plans={[plan]} triggers={{ enquiry: 'Someone enquires' }} can_approve waiting={1} />);
        expect(screen.getByText('1 plan waiting for you to approve the wording. Read each one, then approve it.')).toBeTruthy();
        expect(screen.getByText('Waiting for approval')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Read wording' }));
        expect(screen.getByText('Bea Buyer').getAttribute('href')).toBe('/agency/contacts/3');
        fireEvent.click(screen.getByRole('button', { name: 'Approve wording' }));
        expect(routerPost).toHaveBeenCalledWith('/agency/plans/7/approve', {}, { preserveScroll: true });
        expect(screen.queryByRole('button', { name: 'Delete' })).toBeNull(); // ready-made plans are switched off, not deleted
    });

    it('builds a plan as a simple list of steps', () => {
        render(<PlansManager area="agent" plans={[]} triggers={{ manual: 'You add people yourself' }} can_approve={false} waiting={0} />);
        fireEvent.click(screen.getByRole('button', { name: 'New plan' }));
        fireEvent.change(screen.getByLabelText('Plan name'), { target: { value: 'Check in' } });
        fireEvent.change(screen.getByLabelText('Subject'), { target: { value: 'Hi {first_name}' } });
        fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'Just checking in.' } });
        fireEvent.click(screen.getByRole('button', { name: 'Add a step' }));
        fireEvent.click(screen.getByRole('button', { name: 'Save plan' }));
        expect(routerPost.mock.calls.at(-1)?.[0]).toBe('/agent/plans');
        expect(routerPost.mock.calls.at(-1)?.[1]).toEqual({
            name: 'Check in',
            trigger: 'manual',
            steps: [
                { type: 'email', subject: 'Hi {first_name}', body: 'Just checking in.' },
                { type: 'wait', days: 3 },
            ],
        });
    });
});
