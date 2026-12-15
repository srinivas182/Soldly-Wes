<?php

namespace App\Domain\Listing\Reels;

use App\Domain\Agency\Models\Agency;
use App\Domain\Brand\BrandKits;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Leads\AppraisalQr\AppraisalQrCode;
use App\Domain\Leads\AppraisalQr\AppraisalQrs;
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
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Listing reels (Sprint 16.4): a branded vertical video made from each live listing's photos, remade
 * when the photos, price, headline, next open home or brand change. Shown on the listing page and
 * downloadable for Instagram, TikTok and Facebook.
 *
 * Sprint 46.2: also square (feeds) and landscape (Facebook, YouTube); the owner chooses the photos,
 * their order and the length; altered photos are labelled in the video; agency listings end with
 * the agent's Appraisal QR; music from HQ's royalty-free library only when the owner picks a track.
 */
class ListingReels
{
    public const MIN_PHOTOS = 2;

    /** Video length in seconds => the most photos it uses. */
    public const LENGTHS = [15 => 5, 30 => 8, 60 => 15];

    public const DEFAULT_LENGTH = 30;

    /** The extra shapes, made next to the vertical reel. */
    public const SHAPES = [
        'vertical' => ['label' => 'Vertical 9:16, for Reels, TikTok and Stories', 'width' => 1080, 'height' => 1920],
        'square' => ['label' => 'Square 1:1, for Facebook and Instagram feeds', 'width' => 1080, 'height' => 1080],
        'landscape' => ['label' => 'Landscape 16:9, for Facebook, YouTube and your website', 'width' => 1920, 'height' => 1080],
    ];

    public function __construct(
        private readonly ReelRenderer $renderer,
        private readonly MarketingData $data,
        private readonly MediaStore $store,
        private readonly PublicListings $public,
        private readonly BrandKits $brands,
        private readonly AppraisalQrs $qrs,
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
        $settings = $this->settings($listing);
        $track = $this->track($settings['music']);

        return hash('sha256', (string) json_encode([
            array_map(fn (ListingMedia $m) => [$m->id, $m->updated_at?->timestamp, $m->is_digitally_altered], $photos),
            $this->public->price($listing), $listing->headline, $listing->status->value, $listing->bedrooms, $listing->bathrooms, $listing->car_spaces,
            $this->nextOpenHome($listing), $brand->colour(), $brand->logoReversedPath ?? $brand->logoPath, $brand->name,
            $settings['length'], $track?->id, $track?->path, $settings['qr'] && $listing->agency_id !== null, $listing->lead_agent_id, 'v2',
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
            $settings = $this->settings($listing);
            $chosen = $this->photos($listing);
            $photos = [];
            $altered = [];
            foreach ($chosen as $media) {
                $bytes = $this->store->get($media->variant_paths['large'] ?? (string) $media->path);
                if ($bytes !== null) {
                    $photos[] = $bytes;
                    $altered[] = (bool) $media->is_digitally_altered;
                }
            }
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
            $brandName = $d['brand']['name'] !== '' ? $d['brand']['name'] : null;
            $agent = $l['agent']['name'] ?? null;
            $qr = $settings['qr'] ? $this->qrCode($listing) : null;
            $track = $this->track($settings['music']);
            $endSeconds = (float) config('reels.end_seconds', 4);
            $plan = [
                'photos' => $photos,
                'captions' => array_slice(array_pad($captions, $count, ''), 0, $count),
                'altered' => $altered,
                'end' => array_values(array_filter([
                    $l['address'],
                    $l['price'],
                    $next !== null ? 'Open home '.$next : ($rental ? 'Apply online' : 'Enquire online'),
                    is_string($agent) && $agent !== '' ? implode(' · ', array_filter([$agent, $brandName])) : $brandName,
                    $l['short_url'] !== '' ? $l['short_url'] : null,
                ])),
                'colour' => $d['brand']['colour'],
                'text' => $d['brand']['text'],
                'logo' => $d['brand']['logo'],
                'qr' => $qr !== null ? $this->qrs->png($qr, 8) : null,
                'qr_label' => 'Scan for a free appraisal',
                'music' => $track !== null ? $this->store->get($track->path) : null,
                'seconds_per_photo' => max(2.5, min(8.0, ($settings['length'] - $endSeconds) / max(1, $count))),
                'end_seconds' => $endSeconds,
                'width' => (int) config('reels.width', 1080),
                'height' => (int) config('reels.height', 1920),
                'fps' => (int) config('reels.fps', 30),
            ];
            $base = "reels/{$listing->id}/".substr($print, 0, 16);
            $old = [$reel->path, $reel->poster_path, ...array_merge(...array_values(array_map(fn (array $f) => [$f['path'], $f['poster_path']], $reel->files ?? [])))];
            $out = $this->renderer->render($plan);
            $this->store->put("{$base}.mp4", $out['video'], 'video/mp4');
            $this->store->put("{$base}.jpg", $out['poster'], 'image/jpeg');
            $files = [];
            foreach (['square', 'landscape'] as $shape) {
                $made = $this->renderer->render([...$plan, 'width' => self::SHAPES[$shape]['width'], 'height' => self::SHAPES[$shape]['height']]);
                $this->store->put("{$base}-{$shape}.mp4", $made['video'], 'video/mp4');
                $this->store->put("{$base}-{$shape}.jpg", $made['poster'], 'image/jpeg');
                $files[$shape] = ['path' => "{$base}-{$shape}.mp4", 'poster_path' => "{$base}-{$shape}.jpg", 'size_bytes' => strlen($made['video'])];
            }
            foreach (array_filter($old, fn ($p) => $p !== null && ! str_starts_with((string) $p, $base)) as $path) {
                $this->store->delete((string) $path);
            }
            $reel->fill(['status' => 'ready', 'path' => "{$base}.mp4", 'poster_path' => "{$base}.jpg", 'made_from' => $print, 'seconds' => $out['seconds'],
                'size_bytes' => strlen($out['video']), 'files' => $files, 'error' => null, 'made_at' => now()])->save();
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
     * @return array<string, mixed>|null
     */
    public function present(Listing $listing): ?array
    {
        $reel = $this->for($listing);
        $due = $this->due($listing);
        if ($reel === null && ! $due) {
            return null;
        }
        $ready = $reel !== null && $reel->status === 'ready' && $reel->path !== null;
        $settings = $this->settings($listing);
        $shapes = [];
        foreach (self::SHAPES as $shape => $info) {
            $has = $ready && ($shape === 'vertical' || isset($reel->files[$shape]));
            $shapes[] = ['shape' => $shape, 'label' => $info['label'], 'size' => "{$info['width']} × {$info['height']}",
                'video' => $has ? $this->signed($reel, 'mp4', false, $shape) : null, 'download' => $has ? $this->signed($reel, 'mp4', true, $shape) : null];
        }
        $chosen = array_map(fn (ListingMedia $m) => $m->id, $this->photos($listing));

        return [
            'status' => $reel === null ? 'none' : $reel->status,
            'poster' => $ready ? $this->signed($reel, 'jpg', false) : null,
            'video' => $ready ? $this->signed($reel, 'mp4', false) : null,
            'download' => $ready ? $this->signed($reel, 'mp4', true) : null,
            'seconds' => $reel?->seconds !== null ? (float) $reel->seconds : null,
            'made_at' => $reel?->made_at?->toIso8601String(),
            'due' => $due,
            'error' => $reel?->error,
            'shapes' => $shapes,
            'settings' => ['photo_ids' => $chosen, 'length' => $settings['length'], 'music' => $this->track($settings['music'])?->id, 'qr' => $settings['qr']],
            'photos' => $this->allPhotos($listing)->map(fn (ListingMedia $m) => ['id' => $m->id, 'thumb' => $this->store->url($m->variant_paths['medium'] ?? $m->variant_paths['large'] ?? (string) $m->path),
                'altered' => (bool) $m->is_digitally_altered])->values()->all(),
            'lengths' => array_map(fn (int $sec, int $max) => ['seconds' => $sec, 'photos' => $max], array_keys(self::LENGTHS), self::LENGTHS),
            'tracks' => ReelMusicTrack::query()->where('active', true)->orderBy('name')->get()->map(fn (ReelMusicTrack $t) => ['id' => $t->id, 'label' => $t->label()])->all(),
            'qr_available' => $listing->agency_id !== null,
        ];
    }

    /**
     * The owner's choices for the video (Sprint 46.2). Photos must be this listing's; unknown or
     * inactive music is ignored. Returns the saved reel row (pending until made).
     *
     * @param  array{photo_ids?: list<int>, length?: int, music?: int|null, qr?: bool}  $input
     */
    public function choose(Listing $listing, array $input): ListingReel
    {
        $mine = $this->allPhotos($listing)->pluck('id')->all();
        $ids = array_values(array_unique(array_filter(array_map('intval', $input['photo_ids'] ?? []), fn (int $id) => in_array($id, $mine, true))));
        $length = (int) ($input['length'] ?? self::DEFAULT_LENGTH);
        $music = isset($input['music']) ? $this->track((int) $input['music'])?->id : null;
        $reel = ListingReel::query()->firstOrNew(['listing_id' => $listing->id]);
        $reel->settings = ['photo_ids' => $ids, 'length' => array_key_exists($length, self::LENGTHS) ? $length : self::DEFAULT_LENGTH, 'music' => $music, 'qr' => (bool) ($input['qr'] ?? true)];
        if (! $reel->exists) {
            $reel->status = 'pending';
        }
        $reel->save();

        return $reel;
    }

    /**
     * @return array{photo_ids: list<int>, length: int, music: int|null, qr: bool}
     */
    private function settings(Listing $listing): array
    {
        $s = $this->for($listing)?->settings ?? [];
        $length = (int) ($s['length'] ?? self::DEFAULT_LENGTH);

        return [
            'photo_ids' => array_values(array_map('intval', $s['photo_ids'] ?? [])),
            'length' => array_key_exists($length, self::LENGTHS) ? $length : self::DEFAULT_LENGTH,
            'music' => isset($s['music']) ? (int) $s['music'] : null,
            'qr' => (bool) ($s['qr'] ?? true),
        ];
    }

    private function track(?int $id): ?ReelMusicTrack
    {
        return $id !== null ? ReelMusicTrack::query()->where('active', true)->find($id) : null;
    }

    /** The lead agent's Appraisal QR (or the agency's) for the end card; private sales have none. */
    private function qrCode(Listing $listing): ?AppraisalQrCode
    {
        if ($listing->agency_id === null) {
            return null;
        }
        $agency = Agency::query()->find($listing->agency_id);
        if ($agency === null) {
            return null;
        }
        $agent = $listing->lead_agent_id !== null ? User::query()->find($listing->lead_agent_id) : null;

        return $this->qrs->for($agency, $agent)->first();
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

    private function signed(ListingReel $reel, string $ext, bool $download, string $shape = 'vertical'): string
    {
        $params = ['reel' => $reel->id, 'ext' => $ext, 'download' => $download ? 1 : 0];
        if ($shape !== 'vertical') {
            $params['shape'] = $shape;
        }

        return URL::temporarySignedRoute('listing-reels.file', now()->addHours(2), $params);
    }

    /**
     * The photos the video uses: the owner's choice and order, or cover first by position, up to the
     * most the chosen length allows.
     *
     * @return list<ListingMedia>
     */
    private function photos(Listing $listing): array
    {
        $settings = $this->settings($listing);
        $all = $this->allPhotos($listing);
        if ($settings['photo_ids'] !== []) {
            $byId = $all->keyBy('id');
            $all = collect($settings['photo_ids'])->map(fn (int $id) => $byId->get($id))->filter()->values();
        }

        return array_values($all->take(self::LENGTHS[$settings['length']])->all());
    }

    /** @return Collection<int, ListingMedia> */
    private function allPhotos(Listing $listing): Collection
    {
        return $listing->media()->where('type', MediaType::Photo->value)->orderByDesc('is_hero')->orderBy('position')->get()
            ->filter(fn (ListingMedia $m) => isset($m->variant_paths['large']))->values()->toBase();
    }

    private function nextOpenHome(Listing $listing): ?string
    {
        $next = Inspection::query()->with('listing')->where('listing_id', $listing->id)->where('type', InspectionType::OpenHome->value)->upcoming()->first();

        return $next !== null ? InspectionTimes::label($next) : null;
    }
}
