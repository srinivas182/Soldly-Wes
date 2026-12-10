<?php

namespace App\Domain\Listing\Reels;

use App\Domain\Brand\BrandKits;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Listing\Enums\InspectionType;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Templates\MarketingData;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Listing reels (Sprint 16.4): a branded vertical video made from each live listing's photos, remade
 * when the photos, price, headline, next open home or brand change. Shown on the listing page and
 * downloadable for Instagram, TikTok and Facebook.
 */
class ListingReels
{
    public const MIN_PHOTOS = 2;

    public function __construct(
        private readonly ReelRenderer $renderer,
        private readonly MarketingData $data,
        private readonly MediaStore $store,
        private readonly PublicListings $public,
        private readonly BrandKits $brands,
    ) {}

    public function available(): bool
    {
        return $this->renderer->available();
    }

    /**
     * What the reel would be made from, or null when the listing can't have one (not live, or
     * fewer than two photos). Cheap: no photo is read.
     */
    public function fingerprint(Listing $listing): ?string
    {
        if (! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)) {
            return null;
        }
        $photos = $this->photos($listing);
        if (count($photos) < self::MIN_PHOTOS) {
            return null;
        }
        $brand = $this->brands->forListing($listing);

        return hash('sha256', (string) json_encode([
            array_map(fn (ListingMedia $m) => [$m->id, $m->updated_at?->timestamp], $photos),
            $this->public->price($listing), $listing->headline, $listing->status->value, $listing->bedrooms, $listing->bathrooms, $listing->car_spaces,
            $this->nextOpenHome($listing), $brand->colour(), $brand->logoReversedPath ?? $brand->logoPath, $brand->name, 'v1',
        ]));
    }

    public function for(Listing $listing): ?ListingReel
    {
        return ListingReel::query()->where('listing_id', $listing->id)->first();
    }

    /** True when the listing can have a reel and the current one (if any) was made from something else. */
    public function due(Listing $listing): bool
    {
        $print = $this->fingerprint($listing);
        $reel = $this->for($listing);

        return $print !== null && ($reel === null || $reel->made_from !== $print || $reel->status === 'pending');
    }

    /** Make (or remake) the reel now. Failures are kept on the reel, never thrown. */
    public function make(Listing $listing): ?ListingReel
    {
        $print = $this->fingerprint($listing);
        if ($print === null) {
            return null;
        }
        $reel = ListingReel::query()->firstOrNew(['listing_id' => $listing->id]);
        if ($reel->exists && $reel->status === 'ready' && $reel->made_from === $print) {
            return $reel;
        }

        try {
            $d = $this->data->for($listing);
            $l = $d['listing'];
            $next = $this->nextOpenHome($listing);
            $photos = array_slice($l['photos'], 0, (int) config('reels.max_photos', 8));
            $count = count($photos);
            // The facts, a few at a time, one caption per photo.
            $captions = array_values(array_filter([
                $l['headline'],
                implode(' · ', array_slice($l['facts'], 0, 3)),
                $l['price'],
                $next !== null ? 'Open home '.$next : null,
                ...array_slice($l['features'], 0, 4),
            ], fn ($c) => is_string($c) && trim($c) !== ''));
            $rental = $listing->listing_type === ListingType::Rental;
            $plan = [
                'photos' => $photos,
                'captions' => array_slice(array_pad($captions, $count, ''), 0, $count),
                'end' => array_values(array_filter([
                    $l['address'],
                    $l['price'],
                    $next !== null ? 'Open home '.$next : ($rental ? 'Apply online' : 'Enquire online'),
                    $d['brand']['name'] !== '' ? $d['brand']['name'] : null,
                    $l['short_url'] !== '' ? $l['short_url'] : null,
                ])),
                'colour' => $d['brand']['colour'],
                'text' => $d['brand']['text'],
                'logo' => $d['brand']['logo'],
                'seconds_per_photo' => max(2.75, min(6.0, (float) config('reels.photo_part_seconds', 22) / max(1, $count))),
                'end_seconds' => (float) config('reels.end_seconds', 4),
                'width' => (int) config('reels.width', 1080),
                'height' => (int) config('reels.height', 1920),
                'fps' => (int) config('reels.fps', 30),
            ];
            $out = $this->renderer->render($plan);

            $old = [$reel->path, $reel->poster_path];
            $base = "reels/{$listing->id}/".substr($print, 0, 16);
            $this->store->put("{$base}.mp4", $out['video'], 'video/mp4');
            $this->store->put("{$base}.jpg", $out['poster'], 'image/jpeg');
            foreach (array_filter($old, fn ($p) => $p !== null && ! str_starts_with($p, $base)) as $path) {
                $this->store->delete((string) $path);
            }
            $reel->fill(['status' => 'ready', 'path' => "{$base}.mp4", 'poster_path' => "{$base}.jpg", 'made_from' => $print, 'seconds' => $out['seconds'],
                'size_bytes' => strlen($out['video']), 'error' => null, 'made_at' => now()])->save();
        } catch (Throwable $e) {
            report($e);
            // Keep the last good reel showing; just note the failure for this version.
            $reel->fill(['status' => $reel->path !== null ? 'ready' : 'failed', 'error' => 'We couldn\'t make the reel just now. We\'ll try again within the hour.',
                'made_from' => $reel->path !== null ? $reel->made_from : $print])->save();
        }

        return $reel;
    }

    /**
     * What the owner's marketing panel shows.
     *
     * @return array{status: string, poster: string|null, video: string|null, download: string|null, seconds: float|null, made_at: string|null, due: bool, error: string|null}|null
     */
    public function present(Listing $listing): ?array
    {
        $reel = $this->for($listing);
        $due = $this->due($listing);
        if ($reel === null && ! $due) {
            return null;
        }
        $ready = $reel !== null && $reel->status === 'ready' && $reel->path !== null;

        return [
            'status' => $reel === null ? 'none' : $reel->status,
            'poster' => $ready ? $this->signed($reel, 'jpg', false) : null,
            'video' => $ready ? $this->signed($reel, 'mp4', false) : null,
            'download' => $ready ? $this->signed($reel, 'mp4', true) : null,
            'seconds' => $reel?->seconds !== null ? (float) $reel->seconds : null,
            'made_at' => $reel?->made_at?->toIso8601String(),
            'due' => $due,
            'error' => $reel?->error,
        ];
    }

    /**
     * For the public listing page: the reel at its stable public address.
     *
     * @return array{video: string, poster: string, seconds: float|null}|null
     */
    public function publicReel(Listing $listing): ?array
    {
        $reel = $this->for($listing);
        if ($reel === null || $reel->status !== 'ready' || $reel->path === null) {
            return null;
        }

        return [
            'video' => "/listing-reels/{$listing->public_id}/{$reel->version()}.mp4",
            'poster' => "/listing-reels/{$listing->public_id}/{$reel->version()}.jpg",
            'seconds' => $reel->seconds !== null ? (float) $reel->seconds : null,
        ];
    }

    private function signed(ListingReel $reel, string $ext, bool $download): string
    {
        return URL::temporarySignedRoute('listing-reels.file', now()->addHours(2), ['reel' => $reel->id, 'ext' => $ext, 'download' => $download ? 1 : 0]);
    }

    /** @return list<ListingMedia> */
    private function photos(Listing $listing): array
    {
        return array_values($listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->limit((int) config('reels.max_photos', 8))->get()
            ->filter(fn (ListingMedia $m) => isset($m->variant_paths['large']))->all());
    }

    private function nextOpenHome(Listing $listing): ?string
    {
        $next = Inspection::query()->with('listing')->where('listing_id', $listing->id)->where('type', InspectionType::OpenHome->value)->upcoming()->first();

        return $next !== null ? InspectionTimes::label($next) : null;
    }
}
