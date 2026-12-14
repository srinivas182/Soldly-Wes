import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { ListedOn, Rich } from './listed-on';
import { PackageChannels } from './package-channels';

describe('Listing places (Sprint 37.3)', () => {
    it('names socialrealestate.ai first, then realestate.com.au and Domain, each in bold', () => {
        const { container } = render(<ListedOn />);
        expect(container.textContent).toBe('Listed on socialrealestate.ai, realestate.com.au and Domain');
        expect([...container.querySelectorAll('strong')].map((s) => s.textContent)).toEqual(['socialrealestate.ai', 'realestate.com.au', 'Domain']);
    });

    it('shows only the places a package uses, in the same order', () => {
        const { container } = render(<ListedOn channels={['domain', 'rea']} prefix="" />);
        expect(container.textContent).toBe('realestate.com.au and Domain');
    });

    it('bolds the portal names inside any list text', () => {
        const { container } = render(<Rich text="Listed on realestate.com.au, Domain and more (your own domain too)" />);
        expect([...container.querySelectorAll('strong')].map((s) => s.textContent)).toEqual(['realestate.com.au', 'Domain']);
        expect(container.textContent).toBe('Listed on realestate.com.au, Domain and more (your own domain too)');
    });

    it('lists package channels with socialrealestate.ai first and portals in bold', () => {
        const { container } = render(<PackageChannels channels={['website', 'domain', 'sre', 'rea']} />);
        expect(container.textContent).toBe('Listed on: socialrealestate.ai, realestate.com.au, Domain, our website');
        expect(container.querySelectorAll('strong')).toHaveLength(3);
    });
});
