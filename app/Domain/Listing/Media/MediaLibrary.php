<?php

namespace App\Domain\Listing\Media;

use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * A listing's photos, floor plans, documents, video and virtual tour. Photos are resized and
 * stripped of metadata; the first photo is the cover unless the seller picks another.
 */
class MediaLibrary
{
    public const DOC_KINDS = ['price_guide' => 'Agent price guide', 'disclosure' => 'Disclosure document', 'building_report' => 'Building and pest report', 'strata_report' => 'Strata report', 'other' => 'Other'];

    /** The agent's price guide (Statement of Information in Victoria) is shown to everyone on the listing page (Sprint 67.1). */
    public const PUBLIC_DOC_KINDS = ['price_guide'];

    /** Hashes this close (out of 64 bits) are the same shot, give or take a little cropping or light. */
    private const DUPLICATE_DISTANCE = 6;

    /** This close, it is the same photo added again: refused (Sprint 71.2, Wes's minutes of 31 Dec 2026). */
    private const SAME_PHOTO_DISTANCE = 2;

    public function __construct(private readonly MediaStore $store, private readonly ImageProcessor $images, private readonly AuditLogger $audit) {}

    /**
     * @throws ValidationException
     */
    public function add(Listing $listing, UploadedFile $file, MediaType $type, User $by, ?string $visibility = null, ?string $docKind = null, bool $refuseRepeats = false): ListingMedia
    {
        return $this->addBytes($listing, (string) file_get_contents((string) $file->getRealPath()), $file->getClientOriginalName(), $type, $by, $visibility, $docKind,
            (string) $file->getMimeType(), strtolower($file->getClientOriginalExtension() ?: 'bin'), $refuseRepeats);
    }

    /**
     * The same as add(), for files that did not come from an upload form (imports).
     *
     * @throws ValidationException
     */
    public function addBytes(Listing $listing, string $bytes, string $originalName, MediaType $type, User $by, ?string $visibility = null, ?string $docKind = null, string $mime = 'application/octet-stream', string $extension = 'bin', bool $refuseRepeats = false): ListingMedia
    {
        $this->assertRoom($listing, $type);
        $isPdf = str_starts_with($bytes, '%PDF');
        $folder = 'listings/'.$listing->public_id.'/'.Str::lower((string) Str::ulid());

        $attributes = [
            'listing_id' => $listing->id,
            'type' => $type,
            'disk' => $this->store->name(),
            'position' => (int) $listing->media()->where('type', $type->value)->max('position') + 1,
            'original_name' => Str::limit($originalName, 200, ''),
            'size_bytes' => strlen($bytes),
        ];

        if ($type === MediaType::Document || ($type === MediaType::FloorPlan && $isPdf)) {
            $mime = $isPdf ? 'application/pdf' : $mime;
            $extension = $isPdf ? 'pdf' : $extension;
            $path = "{$folder}/file.{$extension}";
            $this->store->put($path, $bytes, $mime);
            $attributes += ['path' => $path, 'mime_type' => $mime, 'variant_paths' => ['original' => $path], 'checks' => [],
                'visibility' => $type === MediaType::Document ? ($visibility ?? 'private') : null,
                'doc_kind' => $type === MediaType::Document ? ($docKind ?? 'other') : null];
        } else {
            try {
                $processed = $this->images->process($bytes, $type === MediaType::Photo);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['file' => $e->getMessage()]);
            }
            $twin = $type === MediaType::Photo ? $this->twinOf($listing, $processed['phash']) : null;
            // Only a person adding photos in the Studio is stopped; an import keeps every photo it was given, with the warning.
            if ($refuseRepeats && $twin !== null && $twin['distance'] <= self::SAME_PHOTO_DISTANCE) {
                throw ValidationException::withMessages(['file' => "You already have this photo (photo {$twin['position']}). Choose a different photo or angle."]);
            }
            $paths = [];
            foreach ($processed['variants'] as $name => $jpeg) {
                $paths[$name] = "{$folder}/{$name}.jpg";
                $this->store->put($paths[$name], $jpeg, 'image/jpeg');
            }
            $checks = $processed['checks'];
            if ($twin !== null) {
                $checks[] = ['key' => 'duplicate', 'message' => "Looks very like photo {$twin['position']}. Buyers notice repeats; remove one or choose a different angle."];
            }
            $attributes += ['path' => $paths['original'], 'mime_type' => 'image/jpeg', 'width' => $processed['width'], 'height' => $processed['height'],
                'variant_paths' => $paths, 'checks' => $checks, 'phash' => $type === MediaType::Photo ? $processed['phash'] : null,
                'is_hero' => $type === MediaType::Photo && ! $listing->media()->where('type', MediaType::Photo->value)->exists()];
        }

        $media = ListingMedia::query()->create($attributes);
        $this->audit->log('listing.media_added', $listing, [], ['media' => $media->id, 'type' => $type->value], $by);

        return $media;
    }

    /**
     * @throws ValidationException
     */
    public function addLink(Listing $listing, MediaType $type, string $url, User $by): ListingMedia
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (! str_starts_with($url, 'https://')) {
            throw ValidationException::withMessages(['url' => 'Use a link that starts with https://.']);
        }
        if ($type === MediaType::Video && ! preg_match('/(^|\.)(youtube\.com|youtu\.be|vimeo\.com)$/', $host)) {
            throw ValidationException::withMessages(['url' => 'Use a YouTube or Vimeo link for the video.']);
        }
        if ($type === MediaType::VirtualTour && ($problem = TourLinks::problem($url)) !== null) {
            throw ValidationException::withMessages(['url' => $problem]); // iGUIDE and Matterport tours are embedded (Sprint 16.4)
        }

        // One video and one tour per listing: a new link replaces the old one.
        $listing->media()->where('type', $type->value)->get()->each(fn (ListingMedia $m) => $m->delete());
        $media = ListingMedia::query()->create(['listing_id' => $listing->id, 'type' => $type, 'url' => $url, 'position' => 1]);
        $this->audit->log('listing.media_added', $listing, [], ['media' => $media->id, 'type' => $type->value], $by);

        return $media;
    }

    /**
     * Put photos (or floor plans) in this order. The first photo becomes the cover.
     *
     * @param  list<int>  $ids
     */
    public function reorder(Listing $listing, MediaType $type, array $ids): void
    {
        DB::transaction(function () use ($listing, $type, $ids): void {
            $items = $listing->media()->where('type', $type->value)->get()->keyBy('id');
            $position = 1;
            foreach ($ids as $id) {
                $item = $items->get($id);
                if ($item !== null) {
                    $item->forceFill(['position' => $position, 'is_hero' => $type === MediaType::Photo && $position === 1])->save();
                    $items->forget($id);
                    $position++;
                }
            }
            foreach ($items as $item) { // anything not listed keeps its order at the end
                $item->forceFill(['position' => $position++, 'is_hero' => false])->save();
            }
        });
    }

    /**
     * @param  array{caption?: string|null, is_digitally_altered?: bool, visibility?: string, doc_kind?: string, room?: string|null}  $changes
     */
    public function update(ListingMedia $media, array $changes, User $by): void
    {
        if (array_key_exists('room', $changes)) {
            $changes['room_confidence'] = null; // a person chose it
        }
        $media->fill($changes)->save();
        $this->audit->log('listing.media_updated', $media->listing, [], ['media' => $media->id, 'fields' => array_keys($changes)], $by);
    }

    public function remove(ListingMedia $media, User $by): void
    {
        $listing = $media->listing;
        foreach (array_unique([...array_values($media->variant_paths ?? []), ...array_values($media->original_paths ?? [])]) as $path) {
            $this->store->delete($path);
        }
        $wasHero = $media->is_hero;
        $media->delete();

        if ($wasHero && $listing !== null) {
            $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->first()?->forceFill(['is_hero' => true])->save();
        }
        $this->audit->log('listing.media_removed', $listing, ['media' => $media->id], [], $by);
    }

    /**
     * Media for the studio, with short-lived links.
     *
     * @return list<array<string, mixed>>
     */
    public function present(Listing $listing): array
    {
        return array_values($listing->media()->get()->map(fn (ListingMedia $m) => [
            'id' => $m->id,
            'type' => $m->type->value,
            'position' => $m->position,
            'url' => $m->url ?? ($m->variant_paths !== null ? $this->store->url($m->variant_paths['original'] ?? (string) $m->path, 60) : null),
            'thumb' => isset($m->variant_paths['thumb']) ? $this->store->url($m->variant_paths['thumb'], 60) : null,
            'caption' => $m->caption,
            'is_hero' => $m->is_hero,
            'is_digitally_altered' => $m->is_digitally_altered,
            'checks' => $m->checks ?? [],
            'width' => $m->width,
            'height' => $m->height,
            'name' => $m->original_name,
            'visibility' => $m->visibility,
            'doc_kind' => $m->doc_kind,
            'room' => $m->room,
            'room_guessed' => $m->room !== null && $m->room_confidence !== null,
            'coached' => $m->coached_at !== null,
            // AI enhancement (Sprint 44.1)
            'enhance' => $m->enhance_status === null ? null : ['status' => $m->enhance_status, 'mode' => $m->enhance_mode, 'error' => $m->enhance_error,
                'original' => $m->enhance_status === 'done' && isset($m->original_paths['thumb']) ? $this->store->url($m->original_paths['thumb'], 60) : null],
        ])->all());
    }

    /** The position of a photo already on the listing that looks the same, if any. */
    /**
     * The closest photo already on the listing, if it is near enough to be a repeat.
     *
     * @return array{position: int, distance: int}|null
     */
    private function twinOf(Listing $listing, string $hash): ?array
    {
        $best = null;
        $photos = $listing->media()->where('type', MediaType::Photo->value)->whereNotNull('phash')->orderBy('position')->get(['position', 'phash']);
        foreach ($photos as $photo) {
            $distance = ImageProcessor::distance((string) $photo->phash, $hash);
            if ($distance <= self::DUPLICATE_DISTANCE && ($best === null || $distance < $best['distance'])) {
                $best = ['position' => (int) $photo->position, 'distance' => $distance];
            }
        }

        return $best;
    }

    /**
     * @throws ValidationException
     */
    private function assertRoom(Listing $listing, MediaType $type): void
    {
        $limit = match ($type) {
            MediaType::Photo => (int) config('listing.media.max_photos'),
            MediaType::FloorPlan => (int) config('listing.media.max_floor_plans'),
            default => (int) config('listing.media.max_documents'),
        };
        if ($listing->media()->where('type', $type->value)->count() >= $limit) {
            $what = match ($type) {
                MediaType::Photo => 'photos',
                MediaType::FloorPlan => 'floor plans',
                default => 'documents',
            };
            throw ValidationException::withMessages(['file' => "You can add up to {$limit} {$what}. Remove one to add another."]);
        }
    }
}
