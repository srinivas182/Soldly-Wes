import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { SocialCaptions } from './social-captions';

afterEach(() => vi.unstubAllGlobals());

describe('SocialCaptions', () => {
    it('writes a post per platform, shows checks and copies one', async () => {
        const fetchMock = vi.fn(async () => ({
            ok: true,
            json: async () => ({
                captions: {
                    facebook: 'FB post',
                    instagram: 'IG post\n#ManlyRealEstate',
                    linkedin: 'LI post',
                    sms: 'Text',
                    alt_text: 'Front of a house',
                },
                issues: { facebook: [{ key: 'claims', message: 'Buyers can’t check this.', found: 'best' }] },
            }),
        }));
        const write = vi.fn();
        vi.stubGlobal('fetch', fetchMock);
        Object.assign(navigator, { clipboard: { writeText: write } });
        render(<SocialCaptions base="/seller/listings/abc" />);
        fireEvent.change(screen.getByLabelText('Tone'), { target: { value: 'premium' } });
        fireEvent.click(screen.getByRole('button', { name: /Write the posts/ }));
        expect(await screen.findByText('FB post')).toBeInTheDocument();
        expect(JSON.parse((fetchMock.mock.calls[0] as unknown as [string, RequestInit])[1].body as string)).toEqual({
            moment: 'just_listed',
            tone: 'premium',
        });
        expect(screen.getByText(/Buyers can’t check this/)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Copy the LinkedIn post' }));
        expect(write).toHaveBeenCalledWith('LI post');
    });
});
