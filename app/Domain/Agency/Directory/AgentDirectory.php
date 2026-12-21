<?php

namespace App\Domain\Agency\Directory;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\PlaceQuery;
use App\Domain\Leads\Models\AgentSetting;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Find an agent on the main site (Sprint 29.3): every agent an agency shows on its storefront,
 * from active agencies whose storefront shows on the main site. Owners compare agents by the
 * suburbs they cover, their homes on sale and sold, and reviews from their sellers.
 */
class AgentDirectory
{
    /** At most this many agents in one appraisal request (owner decision, 13 December 2026). */
    public const MAX_PICKS = 3;

    /** "Find a Soldly agency" shows on the main site once this many agencies are listed (Sprint 52.1, owner 21 Dec 2026). */
    public const OPEN_AT = 10;

    /** Agencies listed on the main site, counted for the menu (cached for ten minutes). */
    public function agencyCount(): int
    {
        return (int) Cache::remember('directory:agency-count', 600, fn () => $this->storefronts()->count());
    }

    /** True once enough agencies are listed to show "Find a Soldly agency". */
    public function isOpen(): bool
    {
        return $this->agencyCount() >= self::OPEN_AT;
    }

    /**
     * Storefronts of agencies that appear on the main site, keyed by agency id.
     *
     * @return Collection<int, Storefront>
     */
    public function storefronts(): Collection
    {
        return Storefront::query()->active()->whereNotNull('agency_id')->where('is_house', false)->where('show_on_main_site', true)
            ->whereHas('agency', fn (Builder $q) => $q->where('status', AgencyStatus::Active->value))
            ->with('agency')
            ->get()
            ->keyBy(fn (Storefront $s) => (int) $s->agency_id);
    }

    /**
     * Agents shown in the directory, optionally near a suburb or postcode, or by name.
     *
     * @return list<array<string, mixed>>
     */
    public function search(?string $place, ?string $name): array
    {
        $storefronts = $this->storefronts();
        $query = $this->profiles($storefronts->keys()->all());

        if (($name = trim((string) $name)) !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($name)).'%';
            $query->whereHas('user', fn (Builder $q) => $q->whereRaw("lower(name) like ? escape '!'", [$like]));
        }
        if (($place = trim((string) $place)) !== '') {
            $userIds = $this->coveringUsers($place);
            $query->whereIn('user_id', $userIds === [] ? [0] : $userIds);
        }

        $profiles = $query->with('user:id,name')->get();

        return $this->cards($profiles, $storefronts);
    }

    /**
     * Directory agents who cover a suburb: its territory, their homes there, or their office
     * (Sprint 29.5, "match me with agents").
     *
     * @return Collection<int, AgentProfile>
     */
    public function forSuburb(Suburb $suburb): Collection
    {
        $userIds = $this->coveringUsers($suburb->label());

        return $userIds === [] ? collect() : $this->profiles($this->storefronts()->keys()->all())->whereIn('user_id', $userIds)->with('user:id,name')->get();
    }

    /**
     * Every agent in the directory, for the sitemap (Sprint 29.10).
     *
     * @return Collection<int, AgentProfile>
     */
    public function profilesForSitemap(int $limit = 5000): Collection
    {
        return $this->profiles($this->storefronts()->keys()->all())->with('user:id,name')->limit($limit)->get();
    }

    /** One agent's public profile, or null when they are not in the directory. */
    public function find(int $id): ?AgentProfile
    {
        $storefronts = $this->storefronts();

        return $this->profiles($storefronts->keys()->all())->with('user:id,name')->find($id);
    }

    /**
     * Several agents by id, in the order given, ignoring any not in the directory.
     *
     * @param  list<int>  $ids
     * @return Collection<int, AgentProfile>
     */
    public function findMany(array $ids): Collection
    {
        $storefronts = $this->storefronts();
        $found = $this->profiles($storefronts->keys()->all())->with('user:id,name')->whereKey($ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $found->get($id))->filter()->values();
    }

    /**
     * Cards for the directory and the appraisal form.
     *
     * @param  Collection<int, AgentProfile>  $profiles
     * @param  Collection<int, Storefront>|null  $storefronts
     * @return list<array<string, mixed>>
     */
    public function cards(Collection $profiles, ?Collection $storefronts = null): array
    {
        $storefronts ??= $this->storefronts();
        $userIds = $profiles->pluck('user_id')->all();
        $active = $this->countListings($userIds, [ListingStatus::Active, ListingStatus::UnderOffer]);
        $sold = $this->countListings($userIds, [ListingStatus::Sold], now()->subYear());
        $ratings = $this->ratings($userIds);
        $areas = $this->areas($profiles);

        return array_values($profiles->map(function (AgentProfile $p) use ($storefronts, $active, $sold, $ratings, $areas) {
            $storefront = $storefronts->get($p->agency_id);
            $agency = $storefront?->agency;

            return [
                'id' => $p->id,
                'url' => $this->path($p),
                'name' => (string) $p->user?->name,
                'title' => $p->title,
                'photo' => $p->photo_path !== null ? Storage::disk('public')->url($p->photo_path) : null,
                'agency' => $agency?->name,
                'agency_url' => $storefront !== null ? '/agencies/'.$storefront->slug : null,
                'licence_checked' => $agency !== null && $agency->isLicenceVerified(),
                'areas' => $areas[$p->id] ?? [],
                'for_sale' => $active[$p->user_id] ?? 0,
                'sold' => $sold[$p->user_id] ?? 0,
                'rating' => $ratings[$p->user_id]['rating'] ?? null,
                'reviews' => $ratings[$p->user_id]['count'] ?? 0,
            ];
        })->all());
    }

    /** The public page address: id and name, so a renamed agent keeps their link. */
    public function path(AgentProfile $profile): string
    {
        return '/agent/'.$profile->id.'-'.Str::slug((string) $profile->user?->name);
    }

    /**
     * Agents shown on their agency's storefront, at agencies in the directory.
     *
     * @param  array<int, int>  $agencyIds
     * @return Builder<AgentProfile>
     */
    private function profiles(array $agencyIds): Builder
    {
        return AgentProfile::query()->withoutGlobalScopes()
            ->whereIn('agency_id', $agencyIds === [] ? [0] : $agencyIds)
            ->where('show_on_storefront', true)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('agency_user')
                ->whereColumn('agency_user.agency_id', 'agent_profiles.agency_id')
                ->whereColumn('agency_user.user_id', 'agent_profiles.user_id')
                ->where('agency_user.status', 'active'))
            ->orderBy('position')->orderBy('id');
    }

    /**
     * Agents who cover a place: their territory, their homes for sale or sold there, or their
     * office's suburb.
     *
     * @return list<int>
     */
    private function coveringUsers(string $place): array
    {
        ['name' => $name, 'postcode' => $postcode] = PlaceQuery::parse($place);
        $like = PlaceQuery::like($name);
        $inPlace = function (Builder $q, string $nameColumn) use ($like, $postcode): void {
            if ($like !== null) {
                $q->whereRaw("lower({$nameColumn}) like ? escape '!'", [$like]);
            }
            if ($postcode !== null) {
                $q->where('postcode', $postcode);
            }
        };
        $suburbIds = Suburb::query()->where(fn (Builder $q) => $inPlace($q, 'name'))->pluck('id')->all();

        $users = Listing::acrossAgencies()->whereNotNull('lead_agent_id')
            ->where(fn (Builder $q) => $inPlace($q, 'suburb_name'))
            ->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value, ListingStatus::Sold->value])
            ->pluck('lead_agent_id')->all();
        if ($suburbIds !== []) {
            $users = array_merge($users,
                AgentSetting::query()->whereHas('suburbs', fn (Builder $q) => $q->whereIn('suburbs.id', $suburbIds))->pluck('user_id')->all(),
                AgentProfile::query()->withoutGlobalScopes()->whereIn('office_id', Office::query()->withoutGlobalScopes()->whereIn('suburb_id', $suburbIds)->select('id'))->pluck('user_id')->all(),
            );
        }

        return array_values(array_unique(array_map('intval', $users)));
    }

    /**
     * Homes per agent in the given statuses.
     *
     * @param  array<int|string, mixed>  $userIds
     * @param  list<ListingStatus>  $statuses
     * @return array<int, int>
     */
    private function countListings(array $userIds, array $statuses, mixed $since = null): array
    {
        if ($userIds === []) {
            return [];
        }
        $query = Listing::acrossAgencies()->whereIn('lead_agent_id', $userIds)->whereIn('status', array_map(fn (ListingStatus $s) => $s->value, $statuses));
        if ($since !== null) {
            $query->where('sold_at', '>=', $since);
        }

        return $query->groupBy('lead_agent_id')->selectRaw('lead_agent_id, count(*) as n')->pluck('n', 'lead_agent_id')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Sellers' published reviews of homes each agent sold.
     *
     * @param  array<int|string, mixed>  $userIds
     * @return array<int, array{rating: float, count: int}>
     */
    private function ratings(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $rows = SaleReview::query()->join('listings', 'listings.id', '=', 'sale_reviews.listing_id')
            ->where('sale_reviews.status', 'live')->where('sale_reviews.role', 'seller')->whereNotNull('sale_reviews.rating')
            ->whereIn('listings.lead_agent_id', $userIds)
            ->groupBy('listings.lead_agent_id')
            ->selectRaw('listings.lead_agent_id as agent, avg(sale_reviews.rating) as rating, count(*) as n')
            ->get();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->getAttribute('agent')] = ['rating' => round((float) $row->getAttribute('rating'), 1), 'count' => (int) $row->getAttribute('n')];
        }

        return $out;
    }

    /**
     * Up to five suburbs each agent covers: their territory, else where their homes are.
     *
     * @param  Collection<int, AgentProfile>  $profiles
     * @return array<int, list<string>>
     */
    private function areas(Collection $profiles): array
    {
        if ($profiles->isEmpty()) {
            return [];
        }
        $settings = AgentSetting::query()->whereIn('user_id', $profiles->pluck('user_id'))->with('suburbs:id,name')->get()
            ->groupBy(fn (AgentSetting $s) => $s->agency_id.':'.$s->user_id);
        $listed = Listing::acrossAgencies()->whereIn('lead_agent_id', $profiles->pluck('user_id'))
            ->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value, ListingStatus::Sold->value])
            ->select(['lead_agent_id', 'suburb_name'])->distinct()->get()->groupBy('lead_agent_id');

        $out = [];
        foreach ($profiles as $p) {
            $territory = ($settings->get($p->agency_id.':'.$p->user_id) ?? collect())->flatMap(fn (AgentSetting $s) => $s->suburbs->pluck('name'));
            $names = $territory->isNotEmpty() ? $territory : ($listed->get($p->user_id) ?? collect())->pluck('suburb_name');
            $out[$p->id] = array_values(array_map('strval', $names->filter()->unique()->sort()->take(5)->all()));
        }

        return $out;
    }

    /** An agency's directory entry from its storefront address name, or null. */
    public function agency(string $slug): ?Storefront
    {
        return $this->storefronts()->first(fn (Storefront $s) => $s->slug === $slug);
    }

    /**
     * Agents at one agency in the directory.
     *
     * @return Collection<int, AgentProfile>
     */
    public function team(Agency $agency): Collection
    {
        return $this->profiles([(int) $agency->id])->with('user:id,name')->get();
    }
}
