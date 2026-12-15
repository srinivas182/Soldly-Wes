<?php

namespace App\Domain\Listing\Preview;

use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * See it as buyers will, before submitting (Sprint 44.3): the real public page and search card for any listing state,
 * with photos served through short-lived links, the listing checks beside it, and private share links (7 days, not
 * indexed). For agency listings the vendor can approve from the link.
 */
class ListingPreview
{
    public const DAYS = 7;

    public function __construct(private readonly PublicListings $listings, private readonly MediaStore $store, private readonly ListingChecks $checks, private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> the public page data, photos through short-lived links */
    public function page(Listing $listing): array
    {
        $listing->loadMissing('media');
        $page = $this->listings->page($listing);
        $media = $listing->media->keyBy('id');
        $page['photos'] = array_map(function (array $p) use ($media): array {
            $m = $media->get($p['id']);

            return $m instanceof ListingMedia ? [...$p, 'src' => $this->url($m, 'large'), 'srcset' => $this->srcset($m)] : $p;
        }, $page['photos'] ?? []);
        $page['floor_plans'] = array_map(function (array $p) use ($media): array {
            $m = $media->get($p['id']);

            return $m instanceof ListingMedia ? [...$p, 'src' => $this->url($m, $p['pdf'] ? 'original' : 'large')] : $p;
        }, $page['floor_plans'] ?? []);

        return $page;
    }

    /** @return array<string, mixed> how the card looks in search results and on portals */
    public function card(Listing $listing): array
    {
        $listing->loadMissing('photos');
        $card = $this->listings->card($listing);
        $cover = $listing->photos->sortBy('position')->first();
        if ($cover instanceof ListingMedia) {
            $card['photo'] = $this->url($cover, 'medium');
        }

        return $card;
    }

    /** @return list<array{key: string, label: string, passed: bool, detail: string|null}> */
    public function checklist(Listing $listing): array
    {
        $out = $this->checks->run($listing);
        $altered = $listing->media()->where('type', 'photo')->where('is_digitally_altered', true)->count();
        if ($altered > 0) {
            $out[] = ['key' => 'altered', 'label' => 'Altered photos are labelled', 'passed' => true, 'detail' => $altered.' photo'.($altered === 1 ? ' shows' : 's show').' "Digitally altered".'];
        }

        return $out;
    }

    /** @return array{link: PreviewLink, url: string} */
    public function share(Listing $listing, User $by): array
    {
        $token = Str::random(40);
        $link = PreviewLink::query()->create([
            'listing_id' => $listing->id, 'token_hash' => hash('sha256', $token), 'created_by' => $by->id,
            'can_approve' => $listing->agency_id !== null, 'expires_at' => now()->addDays(self::DAYS),
        ]);
        $this->audit->log('listing.preview_shared', $listing, [], ['link' => $link->id], $by);

        return ['link' => $link, 'url' => url('/preview/'.$token)];
    }

    public function find(string $token): ?PreviewLink
    {
        $link = PreviewLink::query()->with('listing')->where('token_hash', hash('sha256', $token))->first();

        return $link !== null && $link->expires_at->isFuture() ? $link : null;
    }

    public function approve(PreviewLink $link, string $name): void
    {
        if (! $link->can_approve || $link->approved_at !== null) {
            return;
        }
        $link->forceFill(['approved_at' => now(), 'approved_name' => Str::limit(trim($name), 120, '')])->save();
        $this->audit->log('listing.vendor_approved_preview', $link->listing, [], ['link' => $link->id, 'name' => $link->approved_name]);
    }

    /** @return array{at: string, name: string|null}|null the latest vendor approval for this listing */
    public function approval(Listing $listing): ?array
    {
        $link = PreviewLink::query()->where('listing_id', $listing->id)->whereNotNull('approved_at')->latest('approved_at')->first();

        return $link === null ? null : ['at' => $link->approved_at?->copy()->setTimezone('Australia/Sydney')->format('j M Y, g:ia') ?? '', 'name' => $link->approved_name];
    }

    private function url(ListingMedia $m, string $size): string
    {
        return $this->store->url((string) ($m->variant_paths[$size] ?? $m->variant_paths['original'] ?? $m->path), 120);
    }

    private function srcset(ListingMedia $m): string
    {
        $parts = [];
        foreach (PublicListings::SIZES as $size => $w) {
            if (isset($m->variant_paths[$size])) {
                $parts[] = $this->store->url($m->variant_paths[$size], 120)." {$w}w";
            }
        }

        return implode(', ', $parts);
    }
}
