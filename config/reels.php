<?php

/*
| Listing reels (Sprint 16.4): vertical videos made from each listing's photos with ffmpeg on our
| own servers, for Instagram, TikTok and Facebook. No music, so nothing to license. The server
| needs ffmpeg built with libx264 and libfreetype (Ubuntu's ffmpeg package has both).
*/

return [
    'enabled' => (bool) env('SOLDLY_REELS', true),
    'ffmpeg' => env('FFMPEG_BINARY', 'ffmpeg'),
    'width' => 1080,
    'height' => 1920,
    'fps' => 30,
    /** Photos used, and the target length of the photo part in seconds (each photo 2.75 to 6 seconds). */
    'max_photos' => 8,
    'photo_part_seconds' => 22,
    'end_seconds' => 4,
    /** Longest an ffmpeg step may take, in seconds. */
    'timeout' => 240,
];
