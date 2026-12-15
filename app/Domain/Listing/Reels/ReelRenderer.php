<?php

namespace App\Domain\Listing\Reels;

/**
 * Turns a reel plan into an MP4 and a poster image (Sprint 16.4). Since Sprint 46.2 a plan may also
 * mark photos as digitally altered (labelled in the video), carry an Appraisal QR for the end card,
 * and a music track (bytes) that plays under the video and fades out.
 */
interface ReelRenderer
{
    public function available(): bool;

    /**
     * @param  array{photos: list<string>, captions: list<string>, end: list<string>, colour: string, text: string, logo: string|null, seconds_per_photo: float, end_seconds: float, width: int, height: int, fps: int, altered?: list<bool>, qr?: string|null, qr_label?: string, music?: string|null}  $plan
     * @return array{video: string, poster: string, seconds: float}
     */
    public function render(array $plan): array;
}
