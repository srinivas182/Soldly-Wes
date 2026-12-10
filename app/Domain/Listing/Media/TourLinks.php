<?php

namespace App\Domain\Listing\Media;

use Illuminate\Support\Str;

/**
 * 3D tours and walkthrough videos (Sprint 16.4). iGUIDE and Matterport tours are recognised and
 * embedded on the listing page; YouTube and Vimeo videos get a cover image and captions, and only
 * load the player when the buyer presses play.
 */
class TourLinks
{
    /**
     * The tour's provider and its embed address, or null for other tour sites (shown as a link).
     *
     * @return array{provider: string, label: string, embed: string}|null
     */
    public static function tour(?string $url): ?array
    {
        if ($url === null || ! str_starts_with($url, 'https://')) {
            return null;
        }
        $parts = parse_url($url);
        $host = Str::lower((string) ($parts['host'] ?? ''));
        $path = trim((string) ($parts['path'] ?? ''), '/');

        if ($host === 'my.matterport.com' || $host === 'matterport.com') {
            parse_str((string) ($parts['query'] ?? ''), $query);
            $id = is_string($query['m'] ?? null) ? $query['m'] : null;

            return $id !== null && preg_match('/^[A-Za-z0-9]{8,20}$/', $id) === 1
                ? ['provider' => 'matterport', 'label' => 'Matterport 3D tour', 'embed' => 'https://my.matterport.com/show/?m='.$id.'&play=0&qs=1']
                : null;
        }
        if (in_array($host, ['youriguide.com', 'unbranded.youriguide.com'], true)) {
            // The view's id is the first part of the path; /embed/ addresses are already embeds.
            $segments = explode('/', $path);
            $view = ($segments[0] ?? '') === 'embed' ? ($segments[1] ?? '') : ($segments[0] ?? '');

            return preg_match('/^[A-Za-z0-9_-]{3,120}$/', $view) === 1
                ? ['provider' => 'iguide', 'label' => 'iGUIDE 3D tour', 'embed' => "https://{$host}/embed/{$view}/"]
                : null;
        }

        return null;
    }

    /** A problem with a tour link from a known provider, or null when it's fine. */
    public static function problem(string $url): ?string
    {
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
        if (str_ends_with($host, 'matterport.com') && self::tour($url) === null) {
            return 'Use the Matterport share link, which has "?m=" in it.';
        }
        if (str_ends_with($host, 'youriguide.com') && self::tour($url) === null) {
            return 'Use the iGUIDE link to the tour itself, like https://youriguide.com/12_example_st/.';
        }

        return null;
    }

    /**
     * A walkthrough video's player and cover image. The player shows captions when the video has them.
     *
     * @return array{embed: string, cover: string|null, provider: string}|null
     */
    public static function video(?string $url): ?array
    {
        if ($url === null) {
            return null;
        }
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{6,15})~', $url, $m) === 1) {
            return ['provider' => 'youtube', 'embed' => 'https://www.youtube-nocookie.com/embed/'.$m[1].'?cc_load_policy=1&rel=0&autoplay=1', 'cover' => 'https://i.ytimg.com/vi/'.$m[1].'/hqdefault.jpg'];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d{5,12})~', $url, $m) === 1) {
            return ['provider' => 'vimeo', 'embed' => 'https://player.vimeo.com/video/'.$m[1].'?dnt=1&texttrack=en&autoplay=1', 'cover' => null];
        }

        return null;
    }
}
