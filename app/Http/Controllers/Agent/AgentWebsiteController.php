<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Network\AgentSites;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Network\NetworkMembers;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A network agent edits their own website (Sprint 18.2). */
class AgentWebsiteController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly NetworkMembers $members, private readonly AgentSites $sites) {}

    public static function routes(): void
    {
        Route::get('website', [self::class, 'edit'])->name('website');
        Route::post('website', [self::class, 'update'])->middleware('throttle:20,1')->name('website.update');
        Route::post('website/domain', [self::class, 'addDomain'])->middleware('throttle:10,1')->name('website.domain');
        Route::post('website/domain/check', [self::class, 'checkDomain'])->middleware('throttle:20,1')->name('website.domain.check');
        Route::delete('website/domain', [self::class, 'removeDomain'])->name('website.domain.remove');
    }

    public function edit(Request $request): Response
    {
        $site = $this->site($request);
        $storefront = $site->agency->storefront;

        return Inertia::render('areas/agent/website', [
            'site' => [
                'slug' => $site->slug, 'published' => $site->published, 'headline' => $site->headline, 'bio' => $site->bio, 'areas' => $site->areas ?? [],
                'languages' => $site->languages ?? [], 'accent_color' => $site->accent_color, 'hero_url' => $site->heroUrl(),
                'url' => $storefront?->url($site->path()), 'domain' => $site->domain, 'pending_domain' => $site->pending_domain, 'domain_status' => $site->domain_status,
                'domain_error' => $site->domain_error, 'domain_checked_at' => $site->domain_checked_at?->toIso8601String(),
            ],
            'records' => $this->sites->records($site),
            'languages' => AgentSites::LANGUAGES,
            'brand' => ['primary' => $storefront?->primary_color, 'network' => $site->agency->name],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $site = $this->site($request);
        $data = $request->validate([
            'published' => ['boolean'], 'headline' => ['nullable', 'string', 'max:120'], 'bio' => ['nullable', 'string', 'max:3000'],
            'areas' => ['array', 'max:20'], 'areas.*' => ['string', 'max:60'], 'languages' => ['array', 'max:8'], 'languages.*' => [Rule::in(AgentSites::LANGUAGES)],
            'accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'hero' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=1200,min_height=500'],
            'remove_hero' => ['boolean'],
        ], ['hero.dimensions' => 'Use a photo at least 1200 pixels wide and 500 high.', 'accent_color.regex' => 'Choose a colour.']);
        $this->sites->update($site, $data, $request->file('hero'), $this->user($request));

        return back()->with('status', 'Your website is saved.');
    }

    public function addDomain(Request $request): RedirectResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:200']]);
        $this->sites->addDomain($this->site($request), $data['domain'], $this->user($request));

        return back()->with('status', 'Domain added. Add the records below where you bought it.');
    }

    public function checkDomain(Request $request): RedirectResponse
    {
        $problems = $this->sites->checkDomain($this->site($request));

        return back()->with('status', $problems === [] ? 'Your domain is working.' : 'Not working yet: '.$problems[0]);
    }

    public function removeDomain(Request $request): RedirectResponse
    {
        $this->sites->removeDomain($this->site($request), $this->user($request));

        return back()->with('status', 'Domain removed. Your page is still at its network address.');
    }

    private function site(Request $request): AgentSite
    {
        $agency = $this->current->get();
        $member = $agency === null ? null : $this->members->memberFor($this->user($request), $agency->id);
        abort_if($member === null || ! in_array($member->status, ['active', 'paused'], true), 404);

        return $this->sites->ensure($agency->id, $this->user($request))->load('agency.storefront');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
