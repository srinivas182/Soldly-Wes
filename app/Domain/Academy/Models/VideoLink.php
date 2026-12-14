<?php

namespace App\Domain\Academy\Models;

/** YouTube and Vimeo links only (owner decision, Sprint 41): we store the provider and ID and embed privately. */
final class VideoLink
{
    /**
     * Read a pasted link. Returns null for anything that isn't a YouTube or Vimeo video.
     *
     * @return array{provider: string, id: string}|null
     */
    public static function parse(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '' || mb_strlen($url) > 300) {
            return null;
        }
        $patterns = [
            'youtube' => [
                '~^https?://(?:www\.|m\.)?youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)([A-Za-z0-9_-]{11})(?:[?&#].*)?$~',
                '~^https?://youtu\.be/([A-Za-z0-9_-]{11})(?:[?&#].*)?$~',
            ],
            'vimeo' => [
                '~^https?://(?:www\.)?vimeo\.com/(?:video/)?(\d{6,12})(?:/[A-Za-z0-9]+)?(?:[?#].*)?$~',
                '~^https?://player\.vimeo\.com/video/(\d{6,12})(?:[?#].*)?$~',
            ],
        ];
        foreach ($patterns as $provider => $list) {
            foreach ($list as $pattern) {
                if (preg_match($pattern, $url, $m) === 1) {
                    return ['provider' => $provider, 'id' => $m[1]];
                }
            }
        }

        return null;
    }

    public static function embed(?string $provider, ?string $id): ?string
    {
        return match (true) {
            $id === null || $id === '' => null,
            $provider === 'youtube' => 'https://www.youtube-nocookie.com/embed/'.rawurlencode($id).'?rel=0',
            $provider === 'vimeo' => 'https://player.vimeo.com/video/'.rawurlencode($id).'?dnt=1',
            default => null,
        };
    }

    /** A link a person can paste back into the editor. */
    public static function watch(?string $provider, ?string $id): ?string
    {
        return match (true) {
            $id === null || $id === '' => null,
            $provider === 'youtube' => 'https://www.youtube.com/watch?v='.$id,
            $provider === 'vimeo' => 'https://vimeo.com/'.$id,
            default => null,
        };
    }
}
