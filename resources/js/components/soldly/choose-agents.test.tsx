import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { describe, expect, it } from 'vitest';

import { type AgentCardData } from './agent-card';
import { ChooseAgents } from './choose-agents';

const agent = (id: number, name: string, extra: Partial<AgentCardData> = {}): AgentCardData => ({
    id,
    url: `/agent/${id}`,
    name,
    title: null,
    photo: null,
    agency: `${name} Realty`,
    agency_url: null,
    licence_checked: true,
    areas: [],
    for_sale: 2,
    sold: 5,
    rating: null,
    reviews: 0,
    ...extra,
});

function Harness({ max }: { max: number }) {
    const [chosen, setChosen] = useState<number[]>([]);
    return (
        <ChooseAgents
            agents={[agent(1, 'Sam', { rating: 4.8, reviews: 12 }), agent(2, 'Aisha'), agent(3, 'Ben'), agent(4, 'Tom')]}
            max={max}
            chosen={chosen}
            onChange={setChosen}
            legend="Agents who cover Manly NSW 2095"
        />
    );
}

describe('ChooseAgents (Sprint 71.6)', () => {
    it('shows sales and ratings, and stops at the number HQ allows', () => {
        render(<Harness max={2} />);
        expect(screen.getByRole('group', { name: 'Agents who cover Manly NSW 2095' })).toBeInTheDocument();
        expect(screen.getAllByText('5 sold in the last year, 2 for sale now')).toHaveLength(4);
        expect(screen.getByText(/4.8 from 12 reviews/)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('checkbox', { name: 'Choose Sam, Sam Realty' }));
        fireEvent.click(screen.getByRole('checkbox', { name: 'Choose Aisha, Aisha Realty' }));
        expect(screen.getByText('Choose up to 2. 2 chosen.')).toBeInTheDocument();
        expect(screen.getByRole('checkbox', { name: 'Choose Ben, Ben Realty' })).toBeDisabled();

        fireEvent.click(screen.getByRole('checkbox', { name: 'Choose Sam, Sam Realty' }));
        expect(screen.getByRole('checkbox', { name: 'Choose Ben, Ben Realty' })).toBeEnabled();
    });
});
