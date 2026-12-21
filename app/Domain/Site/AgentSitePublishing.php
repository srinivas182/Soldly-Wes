<?php

namespace App\Domain\Site;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Sale\Results\SaleReview;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\Notifications\AgentSiteNotice;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The agency's rules for its agents' websites (Sprint 33.2): what agents may change (the brand
 * lock), whether a principal approves changes before they go live, and how complete each site is.
 *
 * Publishing an agent's site for the first time also makes them a billed agent under per-agent
 * pricing (Sprint 30.1), so with approval on (the default) the principal decides that too.
 */
class AgentSitePublishing
{
    public const LOCKS = [
        'content' => 'Agents pick an agent template and change its text and photos',
        'layout' => 'Agents can also add, remove and move sections and pages',
        'full' => 'Agents can also use any look, including the agency website looks',
    ];

    /** Pages an agent's site may have (the home page plus four). */
    public const MAX_PAGES = 5;

    public function __construct(private readonly SiteBuilder $builder, private readonly AuditLogger $audit) {}

    public function canApprove(User $user, int $agencyId): bool
    {
        return in_array($user->roleIn($agencyId), [AgencyRole::Principal, AgencyRole::Admin], true);
    }

    /**
     * Stops changes the brand lock doesn't allow.
     *
     * @param  list<array<string, mixed>>  $sections
     *
     * @throws ValidationException
     */
    public function assertEdit(Agency $agency, SitePage $page, array $sections, ?string $look): void
    {
        if ($agency->agent_site_lock === 'content') {
            $shape = fn (array $list): array => array_map(fn ($s) => [(string) ($s['id'] ?? ''), (string) ($s['type'] ?? ''), (bool) ($s['hidden'] ?? false)], array_values($list));
            if ($shape($sections) !== $shape($page->draft['sections'] ?? [])) {
                throw ValidationException::withMessages(['sections' => 'Your agency lets you change the text and photos on your pages, not the sections. Ask your principal for more.']);
            }
        }
        // "" and no look are the same: the editor sends "" for the plain look, so an agent whose agency
        // sets the look could not save anything (Wes demo guide, 20 Dec 2026).
        $current = ($page->draft['look'] ?? null) ?: null;
        // Sprint 51.8: an agent template's look is the agent's to pick (owner 21 Dec 2026); the agency's own looks stay the agency's.
        $agentLook = $look !== null && isset(SiteLooks::forAgents()[$look]);
        if ($agency->agent_site_lock !== 'full' && ! $agentLook && $look !== null && ($look ?: null) !== $current) {
            throw ValidationException::withMessages(['look' => 'Your agency sets the look of your pages.']);
        }
    }

    /** @throws ValidationException */
    public function assertCanAddPage(Agency $agency, string $site): void
    {
        if ($agency->agent_site_lock === 'content') {
            throw ValidationException::withMessages(['title' => 'Your agency lets you edit your home page only. Ask your principal to allow more pages.']);
        }
        if (SitePage::query()->where('site', $site)->count() >= self::MAX_PAGES) {
            throw ValidationException::withMessages(['title' => 'Your website can have up to '.self::MAX_PAGES.' pages.']);
        }
    }

    /** @throws ValidationException */
    public function assertCanDelete(Agency $agency): void
    {
        if ($agency->agent_site_lock === 'content') {
            throw ValidationException::withMessages(['page' => 'Your agency lets you edit your pages, not remove them.']);
        }
    }

    /**
     * The agent asks to publish. With approval on (and for anyone who can't approve), the page
     * waits for a principal; otherwise it goes live now.
     *
     * @return 'published'|'requested'
     */
    public function publish(Agency $agency, AgentSite $site, SitePage $page, User $by): string
    {
        if ($agency->agent_site_approval && ! $this->canApprove($by, $agency->id)) {
            $page->forceFill(['review_requested_at' => now(), 'review_requested_by' => $by->id, 'review_note' => null])->save();
            $principals = $agency->members()->wherePivot('status', 'active')->wherePivotIn('role', [AgencyRole::Principal->value, AgencyRole::Admin->value])->get();
            Notification::send($principals, new AgentSiteNotice("{$by->name} would like to publish their website", [
                "{$by->name} has changes to \"{$page->title}\" on their website ready for you to check.",
                $site->published ? 'Approve them and they go live straight away.' : 'This is their first publish: once it is live they count as an agent on your plan.',
            ], 'Check the changes', url('/agency/agent-websites')));
            $this->audit->log('agent_site.review_requested', $agency, [], ['page' => $page->id], $by);

            return 'requested';
        }
        $this->goLive($site, $page, $by);

        return 'published';
    }

    public function approve(Agency $agency, SitePage $page, User $by): void
    {
        $site = $this->siteOf($agency, $page);
        $this->goLive($site, $page, $by);
        $agent = User::query()->find($site->user_id);
        $agent?->notify(new AgentSiteNotice('Your website changes are live', ["{$by->name} approved \"{$page->title}\". It is live now."], 'See your website', url('/agent/website-builder')));
    }

    /** @throws ValidationException */
    public function sendBack(Agency $agency, SitePage $page, User $by, string $note): void
    {
        $site = $this->siteOf($agency, $page);
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'Say what to change.']);
        }
        $page->forceFill(['review_requested_at' => null, 'review_requested_by' => null, 'review_note' => mb_substr(trim($note), 0, 500)])->save();
        $this->audit->log('agent_site.sent_back', $agency, [], ['page' => $page->id], $by);
        User::query()->find($site->user_id)?->notify(new AgentSiteNotice('Your website changes need another look', ["{$by->name} sent \"{$page->title}\" back: {$page->review_note}"], 'Open the builder', url('/agent/website-builder/pages/'.$page->id)));
    }

    /** Take an agent's website off line (it keeps its pages). */
    public function unpublish(Agency $agency, AgentSite $site, User $by): void
    {
        abort_unless($site->agency_id === $agency->id, 404);
        $site->forceFill(['published' => false])->save();
        $this->audit->log('agent_site.unpublished', $agency, [], ['site' => $site->id], $by);
    }

    /** @return Collection<int, SitePage> pages waiting for a principal */
    public function waiting(Agency $agency): Collection
    {
        $keys = AgentSite::query()->where('agency_id', $agency->id)->pluck('id')->map(fn (int $id) => SiteBuilder::forAgent($id));

        return SitePage::query()->whereIn('site', $keys)->whereNotNull('review_requested_at')->orderBy('review_requested_at')->get();
    }

    public function siteOf(Agency $agency, SitePage $page): AgentSite
    {
        $site = SiteBuilder::agentSite($page->site);
        abort_if($site === null || $site->agency_id !== $agency->id, 404);

        return $site;
    }

    /**
     * What makes the site complete, with why each part matters (like Domain's profile meter).
     *
     * @return array{percent: int, items: list<array{key: string, label: string, done: bool, why: string}>}
     */
    public function completeness(AgentSite $site): array
    {
        $profile = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $site->agency_id)->where('user_id', $site->user_id)->first();
        $home = $this->builder->live(SiteBuilder::forAgent($site), '');
        $reviews = SaleReview::query()->where('status', 'live')->where('agency_id', $site->agency_id)->whereHas('listing', fn ($q) => $q->where('lead_agent_id', $site->user_id))->count();
        $photo = $profile?->photo_path;
        $phone = $profile?->phone;
        $licence = $profile?->licence_number;
        $items = [
            ['key' => 'photo', 'label' => 'Your photo', 'done' => $photo !== null || $site->hero_path !== null, 'why' => 'People choose agents they can picture.'],
            ['key' => 'contact', 'label' => 'Phone and licence number', 'done' => filled($phone) && filled($licence), 'why' => 'Sellers check you are licensed before they call.'],
            ['key' => 'headline', 'label' => 'A one-line headline', 'done' => filled($site->headline), 'why' => 'It is the first thing visitors and search engines read.'],
            ['key' => 'bio', 'label' => 'About you (at least 400 characters)', 'done' => mb_strlen((string) $site->bio) >= 400, 'why' => 'Your story is why a seller picks you over the agent down the road.'],
            ['key' => 'areas', 'label' => 'The suburbs you work in', 'done' => count($site->areas ?? []) > 0, 'why' => 'People search for agents by suburb.'],
            ['key' => 'video', 'label' => 'A short video', 'done' => filled($site->video_url), 'why' => 'A minute on video builds trust faster than a page of text.'],
            ['key' => 'reviews', 'label' => 'At least one verified review', 'done' => $reviews > 0, 'why' => 'Ask your last seller; reviews come from real sales only.'],
            ['key' => 'live', 'label' => 'Your website is live', 'done' => $site->published && $home !== null, 'why' => 'Nobody can find a page that isn’t published.'],
        ];
        $done = count(array_filter($items, fn (array $i) => $i['done']));

        return ['percent' => (int) round($done / count($items) * 100), 'items' => $items];
    }

    private function goLive(AgentSite $site, SitePage $page, User $by): void
    {
        $this->builder->publishAs($page, $by);
        $page->forceFill(['review_requested_at' => null, 'review_requested_by' => null, 'review_note' => null])->save();
        if (! $site->published) {
            $site->forceFill(['published' => true])->save(); // counted on the agency's plan from now (Sprint 30.1)
            // Buyers find the agent from the storefront's Our team, until the agency picks its own team (Sprint 48.28).
            $storefront = Storefront::query()->where('agency_id', $site->agency_id)->first();
            if ($storefront !== null && $storefront->team_saved_at === null) {
                $profile = AgentProfile::query()->withoutGlobalScopes()->firstOrNew(['agency_id' => $site->agency_id, 'user_id' => $site->user_id]);
                if (! $profile->exists) {
                    $profile->slug = Str::slug((string) $by->newQuery()->whereKey($site->user_id)->value('name')).'-'.$site->user_id;
                }
                $profile->forceFill(['show_on_storefront' => true])->save();
            }
        }
        $this->audit->log('agent_site.published', $site->agency, [], ['page' => $page->id], $by);
    }
}
