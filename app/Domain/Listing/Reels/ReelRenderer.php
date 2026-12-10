<?php

namespace App\Domain\Listing\Reels;

/** Turns a reel plan into an MP4 and a poster image (Sprint 16.4). */
interface ReelRenderer
{
    public function available(): bool;

    /**
     * @param  array{photos: list<string>, captions: list<string>, end: list<string>, colour: string, text: string, logo: string|null, seconds_per_photo: float, end_seconds: float, width: int, height: int, fps: int}  $plan
     * @return array{video: string, poster: string, seconds: float}
     */
    public function render(array $plan): array;
}
