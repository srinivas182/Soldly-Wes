import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { PostPreview, type PostPreviewData } from './post-preview';

const post: PostPreviewData = {
    channel: 'instagram',
    name: 'Instagram',
    account: 'harbourrealty',
    text: 'Just listed in Manly. A long caption that keeps going well past the cut.',
    shown: 'Just listed in Manly.',
    more: true,
    image: '/img.jpg',
    link: null,
    checks: [
        { key: 'words', label: 'Words and price rules', ok: true, detail: 'No claims found.' },
        { key: 'account', label: 'Account', ok: false, detail: 'harbourrealty needs connecting again.' },
    ],
    ready: false,
};

describe('PostPreview (Sprint 46.3)', () => {
    it('cuts the words at “more” until opened and lists the checks', () => {
        render(<PostPreview post={post} brand="Your page" />);
        expect(screen.getByText(/Just listed in Manly\./)).toBeInTheDocument();
        expect(screen.queryByText(/keeps going/)).not.toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'more' }));
        expect(screen.getByText(/keeps going well past the cut/)).toBeInTheDocument();
        const checks = screen.getByRole('list', { name: 'Instagram checks' });
        expect(checks).toHaveTextContent('needs connecting again');
        expect(screen.getByLabelText('Needs a look')).toBeInTheDocument();
    });

    it('shows LinkedIn as a link card and marks left-out posts', () => {
        render(
            <PostPreview
                post={{
                    ...post,
                    channel: 'linkedin',
                    name: 'LinkedIn',
                    more: false,
                    shown: post.text,
                    link: { url: 'https://harbour.test/l/1', title: 'Sunny home' },
                    left_out: true,
                }}
                brand="Your page"
            />,
        );
        expect(screen.getByText('HARBOUR.TEST')).toBeInTheDocument();
        expect(screen.getByText('Sunny home')).toBeInTheDocument();
        expect(screen.getByText('Left out')).toBeInTheDocument();
    });

    it('plays the vertical video for Instagram Reels with a download', () => {
        render(
            <PostPreview
                post={{ ...post, channel: 'instagram_reels', name: 'Instagram Reels', video: '/v.mp4', download: '/v.mp4?d=1' }}
                brand="You"
            />,
        );
        expect(screen.getByLabelText('Instagram Reels video')).toHaveAttribute('src', '/v.mp4');
        expect(screen.getByRole('link', { name: 'Download the video' })).toHaveAttribute('href', '/v.mp4?d=1');
    });
});
