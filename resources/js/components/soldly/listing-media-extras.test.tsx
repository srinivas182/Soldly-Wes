import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { ListingMediaExtras } from './listing-media-extras';

describe('listing media extras', () => {
    it('only loads the walkthrough and the 3D tour when the buyer asks', () => {
        const { container } = render(
            <ListingMediaExtras
                address="7 Elm Court, Seaview"
                video={{
                    provider: 'youtube',
                    embed: 'https://www.youtube-nocookie.com/embed/abc?cc_load_policy=1',
                    cover: 'https://i.ytimg.com/vi/abc/hqdefault.jpg',
                }}
                tour={{ provider: 'matterport', label: 'Matterport 3D tour', embed: 'https://my.matterport.com/show/?m=abc' }}
                reel={{ video: '/listing-reels/x/0123456789abcdef.mp4', poster: '/listing-reels/x/0123456789abcdef.jpg', seconds: 26 }}
            />,
        );
        expect(container.querySelector('iframe')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: /Play the walkthrough/ }));
        expect(screen.getByTitle('Video walkthrough of 7 Elm Court, Seaview')).toHaveAttribute('src', expect.stringContaining('cc_load_policy=1'));

        fireEvent.click(screen.getByRole('button', { name: 'Open the 3D tour' }));
        expect(screen.getByTitle('Matterport 3D tour of 7 Elm Court, Seaview')).toBeInTheDocument();

        const video = screen.getByLabelText(/26-second video of the photos of 7 Elm Court, Seaview/);
        expect(video).toHaveAttribute('poster', '/listing-reels/x/0123456789abcdef.jpg');
        expect((video as HTMLVideoElement).muted).toBe(true);
    });

    it('shows nothing when there is no reel, video or tour', () => {
        const { container } = render(<ListingMediaExtras address="7 Elm Court" />);
        expect(container).toBeEmptyDOMElement();
    });
});
