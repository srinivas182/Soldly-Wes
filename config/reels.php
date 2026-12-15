<?php

/*
| Listing reels (Sprint 16.4): vertical videos made from each listing's photos with ffmpeg on our
| own servers, for Instagram, TikTok and Facebook. Sprint 46.2 adds square and landscape versions and
| optional music, only from tracks HQ uploads with a licence note (Admin → Templates → Music). The server
| needs ffmpeg built with libx264 and libfreetype (Ubuntu's ffmpeg package has both).
*/

return [
    'enabled' => (bool) env('SOLDLY_REELS', true),
    'ffmpeg' => env('FFMPEG_BINARY', 'ffmpeg'),
    'width' => 1080,
    'height' => 1920,
    'fps' => 30,
    /**
     * Vertical size above; square and landscape sizes, lengths (15, 30 or 60 seconds) and the photos each
     * length uses are in ListingReels (Sprint 46.2). Each photo shows for 2.5 to 8 seconds.
     */
    'end_seconds' => 4,
    /** Longest an ffmpeg step may take, in seconds. */
    'timeout' => 240,
];
