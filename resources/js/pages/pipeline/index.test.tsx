import { createEvent, fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import PipelineIndex from './index';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@/layouts/back-office-shell', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/components/soldly/pipeline-tabs', () => ({ PipelineTabs: () => null }));
vi.mock('@/components/soldly/flash-status', () => ({ FlashStatus: () => null }));
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    router: { post, get: vi.fn() },
    useForm: () => ({ data: {}, setData: vi.fn(), errors: {}, processing: false, post: vi.fn(), transform: vi.fn() }),
    usePage: () => ({ url: '/agency/pipeline', props: {} }),
}));

const deal = {
    id: 7,
    name: 'Rachel Adams',
    address: '9 Pelican Parade',
    stage: 'new',
    agent: 'Sam Lee',
    source: 'website',
    expected_price: null,
    commission: null,
    next_action: null,
    next_action_at: null,
    overdue: false,
};

const stages = { new: 'New', appraisal: 'Appraisal booked', listed: 'Listed', settled: 'Settled', lost: 'Lost' };

function renderBoard() {
    return render(
        <PipelineIndex
            area="agency"
            deals={[deal]}
            stages={stages}
            forecast={{ stages: [], weighted: 0, open: 1 }}
            filters={{}}
            agents={[]}
            offices={[]}
            sources={{}}
            property_types={{}}
        />,
    );
}

/** jsdom has no DataTransfer, so the drag events carry a small stand-in. */
function dataTransfer() {
    const store: Record<string, string> = {};
    return {
        effectAllowed: '',
        dropEffect: '',
        setData: (type: string, value: string) => (store[type] = value),
        getData: (type: string) => store[type] ?? '',
    };
}

function drag(type: 'dragStart' | 'dragOver' | 'drop', el: Element, dt: ReturnType<typeof dataTransfer>) {
    const event = createEvent[type](el);
    Object.defineProperty(event, 'dataTransfer', { value: dt });
    fireEvent(el, event);
}

describe('Pipeline board', () => {
    beforeEach(() => post.mockClear());

    it('moves a prospect when its card is dropped on another stage', () => {
        const { container } = renderBoard();
        const card = container.querySelector('[data-deal="7"]')!;
        const column = container.querySelector('[data-stage="appraisal"]')!;
        const dt = dataTransfer();

        expect(card).toHaveAttribute('draggable', 'true');
        drag('dragStart', card, dt);
        drag('dragOver', column, dt);
        drag('drop', column, dt);

        expect(post).toHaveBeenCalledWith('/agency/pipeline/7/stage', { stage: 'appraisal' }, { preserveScroll: true });
    });

    it('does nothing when the card is dropped back on its own stage', () => {
        const { container } = renderBoard();
        const card = container.querySelector('[data-deal="7"]')!;
        const dt = dataTransfer();

        drag('dragStart', card, dt);
        drag('drop', container.querySelector('[data-stage="new"]')!, dt);

        expect(post).not.toHaveBeenCalled();
    });

    it('moves a prospect with the Move menu, for keyboard and phone users (Sprint 50.2)', () => {
        renderBoard();
        fireEvent.click(screen.getByRole('button', { name: 'Move Rachel Adams' }));
        const menu = screen.getByRole('menu', { name: 'Move Rachel Adams to' });
        expect(within(menu).queryByRole('menuitem', { name: 'New' })).not.toBeInTheDocument(); // its own stage
        fireEvent.click(within(menu).getByRole('menuitem', { name: 'Listed' }));
        expect(post).toHaveBeenCalledWith('/agency/pipeline/7/stage', { stage: 'listed' }, { preserveScroll: true });
    });

    it('asks why before marking a prospect lost (Sprint 50.2)', () => {
        renderBoard();
        fireEvent.click(screen.getByRole('button', { name: 'Move Rachel Adams' }));
        fireEvent.click(screen.getByRole('menuitem', { name: 'Mark as lost…' }));
        const dialog = screen.getByRole('dialog');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Mark as lost' }));
        expect(within(dialog).getByText('Say why it was lost. It helps the agency see patterns.')).toBeInTheDocument();
        expect(post).not.toHaveBeenCalled();
        fireEvent.change(within(dialog).getByLabelText('Why was it lost?'), { target: { value: 'Went with another agent' } });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Mark as lost' }));
        expect(post).toHaveBeenCalledWith(
            '/agency/pipeline/7/stage',
            { stage: 'lost', lost_reason: 'Went with another agent' },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows a compact card with the agent and an overdue next step, and + Add in each column', () => {
        render(
            <PipelineIndex
                area="agency"
                deals={[{ ...deal, next_action: 'Call', next_action_at: 'Mon 21 Dec', overdue: true, commission: 2156000, expected_price: 980000 }]}
                stages={stages}
                forecast={{ stages: [], weighted: 0, open: 1 }}
                filters={{}}
                agents={[]}
                offices={[]}
                sources={{}}
                property_types={{}}
            />,
        );
        expect(screen.getByText('Agent: Sam Lee')).toBeInTheDocument();
        expect(screen.getAllByText('$980k')[0].parentElement).toHaveTextContent('$980k expected · $21,560 fee');
        expect(screen.getByText(/Next: Call · Mon 21 Dec/)).toBeInTheDocument();
        expect(screen.getByText('Next step overdue').nextSibling).toHaveTextContent('1'); // Sprint 55.3
        expect(screen.getAllByText('Overdue:').length).toBeGreaterThan(0);
        expect(screen.getByRole('button', { name: 'Add a prospect to New' })).toBeInTheDocument();
        expect(screen.queryByRole('combobox', { name: /Move Rachel/ })).not.toBeInTheDocument();
    });

    it('opens the new prospect form filled in from a contact (Sprint 50.1)', () => {
        render(
            <PipelineIndex
                area="agent"
                deals={[]}
                stages={stages}
                forecast={{ stages: [], weighted: 0, open: 0 }}
                filters={{}}
                agents={[]}
                offices={[]}
                sources={{}}
                property_types={{}}
                prefill={{ contact_id: 3, name: 'Kim Park', email: 'kim@park.test', phone: '', address: '', message: '' }}
            />,
        );
        expect(screen.getByRole('status')).toHaveTextContent('Filled in from Kim Park');
        expect(screen.getByRole('button', { name: 'Add to the pipeline' })).toBeInTheDocument();
    });

    it('shows the board in a scrolling region', () => {
        renderBoard();
        expect(screen.getByRole('region', { name: 'Pipeline board' })).toBeInTheDocument();
    });
});
