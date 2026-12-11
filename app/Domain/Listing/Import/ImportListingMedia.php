<?php

namespace App\Domain\Listing\Import;

use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Media\MediaLibrary;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Http\SafeUrl;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Copies one photo or floor plan from the old CRM's address into SoldSolo, through the same
 * processing as an upload (sizes, checks, duplicate detection). Public addresses only; 15 MB cap.
 */
class ImportListingMedia implements ShouldQueue
{
    use Queueable;

    public const MAX_BYTES = 15 * 1024 * 1024;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly int $itemId, public readonly string $url, public readonly string $type, public readonly int $userId) {}

    public function handle(MediaLibrary $library, SafeUrl $safeUrl): void
    {
        $item = ListingImportItem::query()->whereKey($this->itemId)->first();
        $listing = $item?->listing_id !== null ? Listing::acrossAgencies()->whereKey($item->listing_id)->first() : null;
        $user = User::query()->whereKey($this->userId)->first();
        if ($item === null || $listing === null || $user === null) {
            return;
        }
        $name = 'import-'.substr(sha1($this->url), 0, 16);
        if ($listing->media()->where('original_name', 'like', $name.'%')->exists()) {
            return; // already copied (a retry)
        }

        $options = $safeUrl->options($this->url);
        $bytes = null;
        if ($options !== null) {
            try {
                $response = Http::withOptions($options)->timeout(30)->get($this->url);
                $bytes = $response->successful() && strlen($response->body()) <= self::MAX_BYTES ? $response->body() : null;
            } catch (Throwable) {
                $bytes = null;
            }
        }
        if ($bytes === null) {
            $this->count($item, 'photos_failed');

            return;
        }

        try {
            $isPdf = str_starts_with($bytes, '%PDF');
            $library->addBytes($listing, $bytes, $name.($isPdf ? '.pdf' : '.jpg'), MediaType::from($this->type), $user, null, null, $isPdf ? 'application/pdf' : 'image/jpeg', $isPdf ? 'pdf' : 'jpg');
            $this->count($item, 'photos_done');
        } catch (Throwable) {
            $this->count($item, 'photos_failed'); // not an image, too small, or the listing is full
        }
    }

    private function count(ListingImportItem $item, string $column): void
    {
        DB::table('listing_import_items')->where('id', $item->id)->increment($column);
    }
}
