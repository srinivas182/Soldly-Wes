import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { DemandSummary } from './demand-summary';

describe('DemandSummary (Sprint 26.2)', () => {
    const few = { count: null, threshold: 3 };

    it('says matching buyers are told when it lists, before it is live', () => {
        render(<DemandSummary demand={few} subject="this home" />);

        expect(screen.getByText(/matching buyers are told when it lists/)).toBeInTheDocument();
    });

    it('says new matching buyers are told once it is live', () => {
        render(<DemandSummary demand={few} subject="this home" listed />);

        expect(screen.getByText(/As more buyers sign up, the ones who match are told about it/)).toBeInTheDocument();
        expect(screen.queryByText(/when it lists/)).not.toBeInTheDocument();
    });
});
