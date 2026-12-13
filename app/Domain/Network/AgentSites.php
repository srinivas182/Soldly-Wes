<?php

namespace App\Domain\Network;

use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Domain\Storefront\Domains\DnsLookup;
use App\Domain\Storefront\Domains\OwnDomains;
use App\Domain\Storefront\Domains\StorefrontDomain;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every network agent's own website (Sprint 18.2): their listings, sold results and verified
 * reviews under the network's brand, at /agents/<slug> on the network's storefront or on the
 * agent's own domain.
 */
class AgentSites
{
    public const LANGUAGES = ['English', 'Mandarin', 'Cantonese', 'Vietnamese', 'Hindi', 'Punjabi', 'Arabic', 'Greek', 'Italian', 'Korean', 'Spanish', 'Tagalog', 'Nepali', 'Japanese'];

    public function __construct(
        private readonly PublicListings $listings,
        private readonly Settings $settings,
        private readonly DnsLookup $dns,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The agent's site, made the first time they need it. Sprint 33.2: every agent has one;
     * outside a network it starts as a draft until a principal approves it (it counts on the plan).
     */
    public function ensure(int $agencyId, User $user, bool $published = true): AgentSite
    {
        $site = AgentSite::query()->where('agency_id', $agencyId)->where('user_id', $user->id)->first();
        if ($site !== null) {
            return $site;
        }
        $base = Str::slug($user->name) ?: 'agent';
        $slug = $base;
        for ($i = 2; AgentSite::query()->where('agency_id', $agencyId)->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return AgentSite::query()->create(['agency_id' => $agencyId, 'user_id' => $user->id, 'slug' => $slug, 'languages' => ['English'], 'published' => $published]);
    }

    /** A published site whose agent is still in the network's team. */
    public function find(Storefront $storefront, string $slug): ?AgentSite
    {
        if ($storefront->agency_id === null) {
            return null;
        }
        $site = AgentSite::query()->with('user')->where('agency_id', $storefront->agency_id)->where('slug', $slug)->where('published', true)->first();

        return $site !== null && $this->current($site) ? $site : null;
    }

    /** The site on the agent's own domain (bare or www), if it's connected. */
    public function forHost(string $host): ?AgentSite
    {
        $host = Str::lower(rtrim($host, '.'));
        $bare = Str::startsWith($host, 'www.') ? Str::after($host, 'www.') : $host;
        $site = AgentSite::query()->where('domain', $bare)->whereIn('domain_status', ['active', 'failing'])->where('published', true)->first();

        return $site !== null && $this->current($site) ? $site : null;
    }

    public function current(AgentSite $site): bool
    {
        return AgencyMembership::query()->where('agency_id', $site->agency_id)->where('user_id', $site->user_id)->where('status', MembershipStatus::Active->value)->exists();
    }

    /**
     * What the public page shows.
     *
     * @return array<string, mixed>
     */
    public function page(AgentSite $site): array
    {
        $user = $site->user;
        $profile = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $site->agency_id)->where('user_id', $user->id)->first();
        $mine = fn () => Listing::acrossAgencies()->with('photos')->where('agency_id', $site->agency_id)->where('lead_agent_id', $user->id);
        $sold = $mine()->whereIn('status', [ListingStatus::Sold->value, ListingStatus::Leased->value])->where('sold_at', '>=', now()->subYear())->latest('sold_at')->get();
        $min = (int) $this->settings->get('results.min_sales', 5);
        $days = $sold->filter(fn (Listing $l) => $l->listed_at !== null && $l->sold_at !== null)->map(fn (Listing $l) => (int) $l->listed_at?->diffInDays($l->sold_at))->sort()->values()->all();
        $reviews = SaleReview::query()->with('listing')->where('status', 'live')->where('agency_id', $site->agency_id)
            ->whereHas('listing', fn ($q) => $q->where('lead_agent_id', $user->id))->latest('submitted_at')->limit(20)->get();

        return [
            'agent' => [
                'slug' => $site->slug, 'name' => $user->name, 'title' => $profile?->title, 'headline' => $site->headline, 'bio' => $site->bio,
                'areas' => $site->areas ?? [], 'languages' => $site->languages ?? [], 'phone' => $profile?->phone, 'licence' => $profile?->licence_number,
                'photo_url' => $profile?->photo_path !== null ? Storage::disk('public')->url($profile->photo_path) : null, 'hero_url' => $site->heroUrl(),
                'accent_color' => $site->accent_color, 'path' => $site->path(),
            ],
            'listings' => $mine()->published()->latest('listed_at')->take(24)->get()->map(fn (Listing $l) => $this->listings->card($l))->values()->all(),
            'sold' => $sold->take(12)->map(fn (Listing $l) => $this->listings->card($l))->values()->all(),
            // Figures only with enough sales to mean something, as on results pages (Sprint 17.2).
            'figures' => count($sold) >= $min ? ['sold' => count($sold), 'median_days' => $days === [] ? null : $days[intdiv(count($days), 2)]] : null,
            'reviews' => [
                'count' => $reviews->count(),
                'average' => $reviews->isEmpty() ? null : round((float) $reviews->avg('rating'), 1),
                'items' => $reviews->map(fn (SaleReview $r) => $r->toPublicArray())->values()->all(),
            ],
        ];
    }

    /**
     * The agent's changes to their site.
     *
     * @param  array{published?: bool, headline?: string|null, bio?: string|null, areas?: list<string>, languages?: list<string>, accent_color?: string|null, remove_hero?: bool, video_url?: string|null}  $data
     */
    public function update(AgentSite $site, array $data, ?UploadedFile $hero, User $by): void
    {
        $site->fill([
            'published' => (bool) ($data['published'] ?? $site->published),
            'headline' => filled($data['headline'] ?? null) ? trim((string) $data['headline']) : null,
            'bio' => filled($data['bio'] ?? null) ? trim(strip_tags((string) $data['bio'])) : null,
            'areas' => array_values(array_unique(array_filter(array_map(fn ($a) => Str::title(trim((string) $a)), $data['areas'] ?? [])))),
            'languages' => array_values(array_intersect(self::LANGUAGES, $data['languages'] ?? [])),
            'accent_color' => $data['accent_color'] ?? null,
            'video_url' => array_key_exists('video_url', $data) ? ($data['video_url'] ?: null) : $site->video_url,
        ]);
        if ($hero !== null) {
            if ($site->hero_path !== null) {
                Storage::disk('public')->delete($site->hero_path);
            }
            $site->hero_path = $hero->store('agent-sites/'.$site->agency_id, 'public') ?: null;
        } elseif (($data['remove_hero'] ?? false) && $site->hero_path !== null) {
            Storage::disk('public')->delete($site->hero_path);
            $site->hero_path = null;
        }
        $site->save();
        $this->audit->log('agent_site.updated', $site->agency, [], ['site' => $site->id], $by);
    }

    /** @throws ValidationException */
    public function addDomain(AgentSite $site, string $input, User $by): void
    {
        if ($site->domain !== null || $site->pending_domain !== null) {
            throw ValidationException::withMessages(['domain' => 'Remove your current domain before adding another.']);
        }
        $domain = OwnDomains::normalise($input);
        if (AgentSite::query()->where('domain', $domain)->orWhere('pending_domain', $domain)->exists()
            || StorefrontDomain::query()->whereIn('host', [$domain, 'www.'.$domain])->exists() || Storefront::query()->whereIn('domain', [$domain, 'www.'.$domain])->exists()) {
            throw ValidationException::withMessages(['domain' => 'That domain is already connected to '.Brand::name().'. Contact us if it\'s yours.']);
        }
        $site->forceFill(['pending_domain' => $domain, 'domain_token' => Str::lower(Str::random(32)), 'domain_status' => 'waiting', 'domain_error' => null])->save();
        $this->audit->log('agent_site.domain_added', $site->agency, [], ['domain' => $domain], $by);
        $this->checkDomain($site);
    }

    /**
     * The records to add, for the instructions.
     *
     * @return list<array{type: string, name: string, value: string, why: string}>
     */
    public function records(AgentSite $site): array
    {
        $domain = $site->pending_domain ?? $site->domain;
        if ($domain === null) {
            return [];
        }
        $out = [['type' => 'CNAME', 'name' => 'www', 'value' => (string) config('soldly.domains.edge_host'), 'why' => 'Sends www.'.$domain.' to your page.']];
        foreach ((array) config('soldly.domains.edge_ips') as $ip) {
            $out[] = ['type' => 'A', 'name' => '@', 'value' => (string) $ip, 'why' => 'Sends '.$domain.' (without www) to your page.'];
        }
        $out[] = ['type' => 'TXT', 'name' => '_soldly', 'value' => 'soldly-verify='.$site->domain_token, 'why' => 'Shows the domain is yours.'];

        return $out;
    }

    /**
     * Check the records. Returns the problems in plain words (none when it's working).
     *
     * @return list<string>
     */
    public function checkDomain(AgentSite $site): array
    {
        $domain = $site->pending_domain ?? $site->domain;
        if ($domain === null) {
            return [];
        }
        $problems = [];
        $txt = $this->dns->records('_soldly.'.$domain, 'TXT');
        if (! in_array('soldly-verify='.$site->domain_token, $txt, true)) {
            $problems[] = $txt === [] ? 'We can\'t see the TXT record named _soldly yet. New records can take up to an hour to show.' : 'The TXT record named _soldly has a different value. Copy it again from this page.';
        }
        $edgeHost = Str::lower((string) config('soldly.domains.edge_host'));
        $edgeIps = array_map('strval', (array) config('soldly.domains.edge_ips'));
        $cname = $this->dns->records($domain, 'CNAME');
        $ips = $this->dns->records($domain, 'A');
        if (! (in_array($edgeHost, $cname, true) || ($ips !== [] && array_diff($ips, $edgeIps) === []))) {
            $problems[] = $ips !== [] ? "{$domain} points to ".implode(', ', $ips).' (probably your old website). Change it to '.implode(' and ', $edgeIps).'.' : "We can't find a record for {$domain} yet.";
        }
        $ok = $problems === [];
        $site->forceFill([
            'domain' => $ok ? $domain : ($site->domain_status === 'active' || $site->domain_status === 'failing' ? $site->domain : null),
            'pending_domain' => $ok ? null : $site->pending_domain,
            'domain_status' => $ok ? 'active' : ($site->domain !== null ? 'failing' : 'waiting'),
            'domain_checked_at' => now(), 'domain_error' => $ok ? null : mb_substr(implode(' ', $problems), 0, 400),
        ])->save();

        return $problems;
    }

    public function removeDomain(AgentSite $site, User $by): void
    {
        $this->audit->log('agent_site.domain_removed', $site->agency, ['domain' => $site->domain ?? $site->pending_domain], [], $by);
        $site->forceFill(['domain' => null, 'pending_domain' => null, 'domain_token' => null, 'domain_status' => null, 'domain_error' => null, 'domain_checked_at' => null])->save();
    }

    /** Waiting domains every run for a week; live ones once a day. */
    public function checkDue(): int
    {
        $count = 0;
        AgentSite::query()->where(fn ($q) => $q->where(fn ($w) => $w->where('domain_status', 'waiting')->where('updated_at', '>=', now()->subWeek()))
            ->orWhere(fn ($w) => $w->whereIn('domain_status', ['active', 'failing'])->where(fn ($c) => $c->whereNull('domain_checked_at')->orWhere('domain_checked_at', '<', now()->subDay()))))
            ->each(function (AgentSite $site) use (&$count): void {
                $this->checkDomain($site);
                $count++;
            });

        return $count;
    }
}
