<?php

namespace App\Domain\Marketplace;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\NearbySuburbs;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\AgencyService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Who can be offered a Get Help task: agencies that are taking jobs, accepted the marketplace
 * terms, have a verified licence and a live paid plan, offer the task, cover the suburb, and (for
 * licensed work) have at least one licensed agent doing marketplace work.
 */
class MarketplaceDirectory
{
    public function __construct(private readonly NearbySuburbs $nearby) {}

    /**
     * @return Collection<int, AgencyMarketplace> with agency and the agency's service for the task
     */
    public function eligible(Suburb $suburb, string $taskType): Collection
    {
        return $this->eligibleAnywhere($taskType)
            ->filter(fn (AgencyMarketplace $m) => $this->distanceKm($m, $suburb) !== null)
            ->values();
    }

    /**
     * Agencies set up to take this kind of task, wherever they work. The demo site uses it when a
     * tester's listing is in a suburb without map coordinates (QA round 4, X-05).
     *
     * @return Collection<int, AgencyMarketplace>
     */
    public function eligibleAnywhere(string $taskType): Collection
    {
        $licensed = (bool) config("marketplace.tasks.{$taskType}.licensed", true);

        return AgencyMarketplace::query()
            ->where('active', true)->whereNotNull('terms_accepted_at')
            ->whereHas('agency', fn ($q) => $q->whereNotNull('licence_verified_at')->where('status', 'active')
                ->whereHas('subscription', fn ($q) => $q->whereIn('status', [SubscriptionStatus::Trialing->value, SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value])))
            ->whereIn('agency_id', AgencyService::query()->where('task_type', $taskType)->where('active', true)->select('agency_id'))
            ->when($licensed, fn ($q) => $q->whereIn('agency_id', AgentProfile::acrossAgencies()->where('marketplace', true)->whereNotNull('licence_number')->select('agency_id')))
            ->with(['agency', 'baseSuburb', 'suburbs'])
            ->get();
    }

    /**
     * Real agencies with real prices for the storefront home (Sprint 10.5): the busiest and
     * best-rated first, or just this agency on its own storefront.
     *
     * @return list<array<string, mixed>>
     */
    public function featured(int $limit = 3, ?int $agencyId = null): array
    {
        $agencies = AgencyMarketplace::query()
            ->where('active', true)->whereNotNull('terms_accepted_at')
            ->when($agencyId !== null, fn ($q) => $q->where('agency_id', $agencyId))
            ->whereHas('agency', fn ($q) => $q->whereNotNull('licence_verified_at')->where('status', 'active')
                ->whereHas('subscription', fn ($q) => $q->whereIn('status', [SubscriptionStatus::Trialing->value, SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value])))
            ->whereIn('agency_id', AgencyService::query()->where('active', true)->select('agency_id'))
            ->with('agency')->get()
            ->map(fn (AgencyMarketplace $m) => $this->card($m->agency))
            ->filter(fn (array $card) => $card['prices'] !== [])
            ->sort(fn (array $a, array $b): int => [$b['jobs'], $b['rating'] ?? 0, $a['name']] <=> [$a['jobs'], $a['rating'] ?? 0, $b['name']])
            ->take($limit);

        return array_values($agencies->all());
    }

    /** Kilometres from the agency's base to the suburb when the agency covers it; null when it doesn't. */
    public function distanceKm(AgencyMarketplace $marketplace, Suburb $suburb): ?float
    {
        $base = $marketplace->baseSuburb;
        $distance = $base !== null && $base->latitude !== null && $suburb->latitude !== null
            ? $this->nearby->distance((float) $base->latitude, (float) $base->longitude, (float) $suburb->latitude, (float) $suburb->longitude)
            : null;
        if ($marketplace->suburbs->contains('id', $suburb->id)) {
            return $distance ?? 0.0;
        }
        if ($marketplace->radius_km !== null && $distance !== null && $distance <= $marketplace->radius_km) {
            return $distance;
        }

        return null;
    }

    public function service(int $agencyId, string $taskType): ?AgencyService
    {
        return AgencyService::query()->where('agency_id', $agencyId)->where('task_type', $taskType)->where('active', true)->first();
    }

    /**
     * What a seller sees about an agency: the profile card.
     *
     * @return array<string, mixed>
     */
    public function card(Agency $agency): array
    {
        $storefront = $agency->storefront;
        $stats = app(AgencyStats::class)->for($agency->id);

        return [
            'id' => $agency->id,
            'slug' => $agency->slug,
            'name' => $agency->name,
            'logo' => $storefront?->logoUrl(),
            'licence' => trim("{$agency->licence_state} {$agency->licence_number}"),
            'rating' => $stats['rating'],
            'reviews' => $stats['reviews'],
            'jobs' => $stats['jobs'],
            'response' => $stats['response_label'],
            'new' => $stats['jobs'] < (int) config('marketplace.ranking.new_agency_jobs', 5),
            'agents' => AgentProfile::acrossAgencies()->with('user')->where('agency_id', $agency->id)->where('marketplace', true)->orderBy('position')->get()
                ->map(fn (AgentProfile $p) => [
                    'name' => $p->user->name ?? '',
                    'photo' => $p->photo_path !== null ? Storage::disk('public')->url($p->photo_path) : null,
                    'licence' => trim("{$p->licence_state} {$p->licence_number}"),
                ])->values()->all(),
            'prices' => AgencyService::query()->where('agency_id', $agency->id)->where('active', true)->get()
                ->sortBy(fn (AgencyService $s) => array_search($s->task_type, array_keys((array) config('marketplace.tasks')), true))
                ->map(fn (AgencyService $s) => ['task' => $s->task_type, 'label' => $s->label(), 'price' => AgencyService::money($s->price_cents)])->values()->all(),
        ];
    }
}
