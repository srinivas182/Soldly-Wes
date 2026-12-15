<?php

namespace App\Domain\Listing\Media\Enhance;

use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\ImageProcessor;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * AI photo enhancement with honest labels (Sprint 44.1).
 *
 * Two kinds, shown plainly: "touch" (light, colour, straight walls, lens, privacy blur: the photo still shows what is
 * there, no label) and "change" (also a clear sky in place of the real one: labelled "Digitally altered" and the label
 * can't be removed while that version is used). The photo as uploaded is always kept for "Use original".
 * Agencies use AI credits; private sellers use their package's allowance.
 */
class PhotoEnhancer
{
    public const MODES = ['touch', 'change'];

    public function __construct(
        private readonly Autoenhance $api,
        private readonly AiCredits $credits,
        private readonly MediaStore $store,
        private readonly ImageProcessor $images,
        private readonly AuditLogger $audit,
    ) {}

    public function available(): bool
    {
        return $this->api->available();
    }

    public function creditsPerPhoto(): int
    {
        return max(1, (int) config('listing.autoenhance.credits_per_photo', 4));
    }

    /** @return array<string, mixed> Autoenhance settings for a mode */
    public static function settings(string $mode): array
    {
        $touch = ['enhance' => true, 'lens_correction' => true, 'perspective_correction' => true, 'privacy' => true, 'sky_replacement' => false];

        return $mode === 'change' ? [...$touch, 'sky_replacement' => true, 'cloud_type' => 'CLEAR'] : $touch;
    }

    /**
     * What the person sees about cost before enhancing.
     *
     * @return array{kind: 'credits', per_photo: int, left: int}|array{kind: 'package', included: int, left: int}
     */
    public function allowance(Listing $listing): array
    {
        if ($listing->agency_id !== null) {
            return ['kind' => 'credits', 'per_photo' => $this->creditsPerPhoto(), 'left' => $this->credits->left($listing->agency_id)];
        }
        $included = (int) ($listing->package->photo_enhancements ?? 0);

        return ['kind' => 'package', 'included' => $included, 'left' => max(0, $included - $this->used($listing))];
    }

    /** @throws ValidationException */
    public function start(ListingMedia $media, string $mode, User $by): void
    {
        $listing = $this->listingOf($media);
        if (! $this->available()) {
            throw ValidationException::withMessages(['enhance' => 'Photo enhancement isn’t switched on yet.']);
        }
        if ($media->type !== MediaType::Photo || ! in_array($mode, self::MODES, true)) {
            throw ValidationException::withMessages(['enhance' => 'Only photos can be enhanced.']);
        }
        if (in_array($media->enhance_status, ['queued', 'processing'], true)) {
            throw ValidationException::withMessages(['enhance' => 'This photo is already being enhanced.']);
        }
        $reference = 'photo:'.$media->id.':'.Str::lower((string) Str::ulid());
        if ($listing->agency_id !== null) {
            if (! $this->credits->spend($listing->agency_id, 'photo_enhance', $by->id, $reference, $this->creditsPerPhoto())) {
                throw ValidationException::withMessages(['enhance' => 'Not enough AI credits. Each photo uses '.$this->creditsPerPhoto().'. Top up on the AI credits page.']);
            }
        } else {
            $allow = $this->allowance($listing);
            if ($allow['left'] < 1) {
                throw ValidationException::withMessages(['enhance' => $allow['included'] === 0
                    ? 'Your package doesn’t include photo enhancement.' : 'You’ve used all '.$allow['included'].' enhanced photos in your package.']);
            }
        }
        if ($listing->agency_id === null) {
            Listing::query()->whereKey($listing->id)->increment('photo_enhancements_used');
        }
        $media->forceFill([
            'original_paths' => $media->original_paths ?? $media->variant_paths,
            'enhance_status' => 'queued', 'enhance_mode' => $mode, 'enhance_reference' => $reference,
            'enhance_error' => null, 'enhance_image_id' => null, 'enhance_checks' => 0,
        ])->save();
        $this->audit->log('listing.photo_enhance_started', $listing, [], ['media' => $media->id, 'mode' => $mode], $by);
        EnhancePhoto::dispatch($media->id)->afterCommit();
    }

    /** Sends the original to Autoenhance. */
    public function submit(ListingMedia $media): void
    {
        $original = $this->store->get((string) ($media->original_paths['original'] ?? $media->path));
        if ($original === null) {
            $this->fail($media, 'The original photo could not be read.');

            return;
        }
        try {
            $id = $this->api->submit($this->listingOf($media)->public_id.'-'.$media->id, $original, self::settings((string) $media->enhance_mode));
        } catch (\Throwable $e) {
            $this->fail($media, 'Enhancement couldn’t start. Please try again later.');
            report($e);

            return;
        }
        $media->forceFill(['enhance_status' => 'processing', 'enhance_image_id' => $id])->save();
    }

    /** @return bool true when finished (done or failed), false to check again later */
    public function collect(ListingMedia $media): bool
    {
        if ($media->enhance_status !== 'processing' || $media->enhance_image_id === null) {
            return true;
        }
        $media->forceFill(['enhance_checks' => $media->enhance_checks + 1])->save();
        try {
            $result = $this->api->result((string) $media->enhance_image_id);
        } catch (\Throwable $e) {
            report($e);

            return $this->giveUpIfLate($media);
        }
        if ($result['state'] === 'working') {
            return $this->giveUpIfLate($media);
        }
        if ($result['state'] === 'failed') {
            $this->fail($media, $result['reason'] ?? 'Autoenhance could not enhance this photo.');

            return true;
        }
        try {
            $processed = $this->images->process($result['bytes'], false);
        } catch (InvalidArgumentException) {
            $this->fail($media, 'The enhanced photo came back unreadable.');

            return true;
        }
        $folder = 'listings/'.$this->listingOf($media)->public_id.'/'.Str::lower((string) Str::ulid());
        $paths = [];
        foreach ($processed['variants'] as $name => $jpeg) {
            $paths[$name] = "{$folder}/{$name}.jpg";
            $this->store->put($paths[$name], $jpeg, 'image/jpeg');
        }
        $old = $media->variant_paths ?? [];
        DB::transaction(function () use ($media, $paths, $processed): void {
            $media->forceFill([
                'path' => $paths['original'], 'variant_paths' => $paths, 'width' => $processed['width'], 'height' => $processed['height'],
                'enhance_status' => 'done', 'enhanced_at' => now(),
                // A photo that shows something that isn't really there must say so.
                'is_digitally_altered' => $media->enhance_mode === 'change' ? true : $media->is_digitally_altered,
            ])->save();
        });
        $this->forgetFiles($old, $media);
        $this->audit->log('listing.photo_enhanced', $this->listingOf($media), [], ['media' => $media->id, 'mode' => $media->enhance_mode]);

        return true;
    }

    /** "Use original": back to the photo as uploaded. */
    public function revert(ListingMedia $media, User $by): void
    {
        if ($media->original_paths === null || $media->enhance_status !== 'done') {
            throw ValidationException::withMessages(['enhance' => 'This photo hasn’t been enhanced.']);
        }
        $old = $media->variant_paths ?? [];
        $wasChange = $media->enhance_mode === 'change';
        $media->forceFill([
            'variant_paths' => $media->original_paths, 'path' => $media->original_paths['original'] ?? $media->path,
            'enhance_status' => null, 'enhance_mode' => null, 'enhance_image_id' => null, 'enhanced_at' => null,
            'is_digitally_altered' => $wasChange ? false : $media->is_digitally_altered,
        ])->save();
        $this->forgetFiles($old, $media);
        $this->audit->log('listing.photo_enhance_reverted', $this->listingOf($media), [], ['media' => $media->id], $by);
    }

    /** Enhanced photos counted against a seller's package (finished or on the way). */
    public function used(Listing $listing): int
    {
        return (int) $listing->photo_enhancements_used;
    }

    private function giveUpIfLate(ListingMedia $media): bool
    {
        if ($media->enhance_checks >= 40) { // about 20 minutes
            $this->fail($media, 'Enhancement took too long. Please try again.');

            return true;
        }

        return false;
    }

    private function fail(ListingMedia $media, string $why): void
    {
        $media->forceFill(['enhance_status' => 'failed', 'enhance_error' => mb_substr($why, 0, 300)])->save();
        $listing = $this->listingOf($media);
        if ($listing->agency_id !== null && $media->enhance_reference !== null) {
            $this->credits->giveBack($listing->agency_id, $media->enhance_reference);
        } elseif ($listing->agency_id === null) {
            Listing::query()->whereKey($media->listing_id)->where('photo_enhancements_used', '>', 0)->decrement('photo_enhancements_used');
        }
    }

    private function listingOf(ListingMedia $media): Listing
    {
        return $media->listing ?? Listing::query()->findOrFail($media->listing_id);
    }

    /** @param  array<string, string>  $old */
    private function forgetFiles(array $old, ListingMedia $media): void
    {
        $keep = array_merge(array_values($media->variant_paths ?? []), array_values($media->original_paths ?? []));
        foreach ($old as $path) {
            if (! in_array($path, $keep, true)) {
                $this->store->delete($path);
            }
        }
    }
}
