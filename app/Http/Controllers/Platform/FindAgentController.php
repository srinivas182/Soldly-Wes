<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Agency\Directory\AgentDirectory;
use App\Domain\Agency\Services\AgentServices;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\MainSiteListings;
use App\Domain\Marketing\Seo\Seo;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Find an agent on the main site (Sprint 29.3): the directory, agent profiles and agency profiles.
 */
class FindAgentController extends Controller
{
    public function __construct(private readonly AgentDirectory $directory) {}

    public function index(Request $request, Seo $seo): Response
    {
        $data = $request->validate(['place' => ['nullable', 'string', 'max:60'], 'name' => ['nullable', 'string', 'max:80'], 'picked' => ['nullable', 'string', 'max:40']]);
        $place = isset($data['place']) ? trim((string) $data['place']) : '';
        $name = isset($data['name']) ? trim((string) $data['name']) : '';
        $seo->set([
            'title' => $place !== '' ? "Real estate agents in {$place}" : 'Find a real estate agent',
            'description' => 'Compare local agents by the suburbs they cover, homes for sale and sold, and sellers’ reviews. Ask up to three for a free appraisal.',
            'indexable' => $name === '',
            'canonical' => $place !== '' ? '/agents?place='.rawurlencode($place) : '/agents',
        ]);

        return Inertia::render('platform/agents', [
            'filters' => ['place' => $place, 'name' => $name],
            'agents' => $this->directory->search($place, $name),
            'maxPicks' => AgentDirectory::MAX_PICKS,
        ]);
    }

    public function show(Request $request, string $slug, Seo $seo, MainSiteListings $listings): Response|RedirectResponse
    {
        $id = (int) Str::before($slug, '-');
        $profile = $id > 0 ? $this->directory->find($id) : null;
        abort_if($profile === null, 404);
        $path = $this->directory->path($profile);
        if ('/agent/'.$slug !== $path) {
            return redirect($path, 301);
        }
        $card = $this->directory->cards(collect([$profile]))[0];
        $storefronts = $listings->storefronts();
        $homes = Listing::acrossAgencies()->with('photos')->where('lead_agent_id', $profile->user_id)->where('agency_id', $profile->agency_id)
            ->published()->latest('listed_at')->limit(6)->get();

        $seo->set([
            'title' => "{$card['name']}, real estate agent".($card['agency'] ? " at {$card['agency']}" : ''),
            'description' => Str::limit(trim(($profile->bio ?? '')) ?: "{$card['name']} sells homes".($card['areas'] !== [] ? ' in '.implode(', ', $card['areas']) : '').'. Ask for a free appraisal.', 300),
            'indexable' => true,
            'canonical' => $path,
        ])->addSchema(array_filter([
            '@type' => 'RealEstateAgent',
            'name' => $card['name'],
            'jobTitle' => $profile->title,
            'image' => $card['photo'],
            'worksFor' => $card['agency'] !== null ? ['@type' => 'RealEstateAgent', 'name' => $card['agency']] : null,
            'areaServed' => $card['areas'] !== [] ? $card['areas'] : null,
            'aggregateRating' => $card['rating'] !== null ? ['@type' => 'AggregateRating', 'ratingValue' => $card['rating'], 'reviewCount' => $card['reviews']] : null,
        ], fn ($v) => $v !== null));

        // Services and fees (Sprint 35.6): only once the seller has confirmed their mobile.
        $services = app(AgentServices::class);
        $lines = $services->lines($profile);
        $unlocked = $lines !== [] && $services->unlocked($request, $profile);

        return Inertia::render('platform/agent', [
            'agent' => [...$card, 'bio' => $profile->bio, 'tagline' => $profile->tagline, 'licence' => $profile->licence_number,
                // Sprint 36.3: the agency's own site (its sub-domain or domain) is where its design lives.
                'agency_website' => $this->directory->storefronts()->firstWhere('agency_id', $profile->agency_id)?->url()],
            'homes' => $homes->map(fn (Listing $l) => $listings->card($l, $storefronts))->values(),
            'services' => [
                'available' => $lines !== [],
                'lines' => $unlocked ? $lines : null,
                'note' => $unlocked ? $profile->services_note : null,
                'codeSentBy' => $request->session()->get('services_code'),
                'consent' => config('consent.agent_services.text'),
            ],
        ]);
    }

    public function agency(string $slug, Seo $seo, MainSiteListings $listings): Response
    {
        $storefront = $this->directory->agency($slug);
        abort_if($storefront === null || $storefront->agency === null, 404);
        $agency = $storefront->agency;
        $storefronts = $listings->storefronts();
        $homes = Listing::acrossAgencies()->with('photos')->where('agency_id', $agency->id)->published()->latest('listed_at')->limit(6)->get();

        $seo->set([
            'title' => "{$agency->name}, real estate agency",
            'description' => Str::limit(trim((string) $storefront->about) ?: "Meet the team at {$agency->name}, see their homes for sale and ask for a free appraisal.", 300),
            'indexable' => true,
            'canonical' => '/agencies/'.$storefront->slug,
        ]);

        return Inertia::render('platform/agency', [
            'agency' => [
                'name' => $agency->name,
                'slug' => $storefront->slug,
                'about' => $storefront->about,
                'logo' => $storefront->logo_path !== null ? Storage::disk('public')->url($storefront->logo_path) : null,
                'website' => $storefront->url(),
                'licence_checked' => $agency->isLicenceVerified(),
            ],
            'team' => $this->directory->cards($this->directory->team($agency)),
            'homes' => $homes->map(fn (Listing $l) => $listings->card($l, $storefronts))->values(),
            'maxPicks' => AgentDirectory::MAX_PICKS,
        ]);
    }
}
