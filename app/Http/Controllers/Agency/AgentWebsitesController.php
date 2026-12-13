<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Enums\MembershipStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\PlanPricing;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Site\AgentSitePublishing;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\SitePages;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Principals: every agent's website, the brand lock, and changes waiting for approval (Sprint 33.2). */
class AgentWebsitesController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly AgentSitePublishing $publishing) {}

    /** Inside the principal-and-admin group. */
    public static function routes(): void
    {
        Route::get('agent-websites', [self::class, 'index'])->name('agent-websites');
        Route::put('agent-websites/rules', [self::class, 'rules'])->middleware('agency.role:principal')->name('agent-websites.rules');
        Route::get('agent-websites/pages/{page}/preview', [self::class, 'preview'])->whereNumber('page')->name('agent-websites.preview');
        Route::post('agent-websites/pages/{page}/approve', [self::class, 'approve'])->whereNumber('page')->name('agent-websites.approve');
        Route::post('agent-websites/pages/{page}/send-back', [self::class, 'sendBack'])->whereNumber('page')->name('agent-websites.send-back');
        Route::post('agent-websites/{site}/unpublish', [self::class, 'unpublish'])->whereNumber('site')->name('agent-websites.unpublish');
    }

    public function index(Request $request, PlanPricing $pricing): Response
    {
        $agency = $this->agency();
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $sites = AgentSite::query()->where('agency_id', $agency->id)->get()->keyBy('user_id');
        $agents = $agency->members()->wherePivot('status', MembershipStatus::Active->value)
            ->wherePivotIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])->orderBy('name')->get();
        $waiting = $this->publishing->waiting($agency);

        return Inertia::render('areas/agency/agent-websites', [
            'rules' => ['lock' => $agency->agent_site_lock, 'approval' => $agency->agent_site_approval, 'locks' => AgentSitePublishing::LOCKS,
                'can_change' => $this->user($request)->roleIn($agency->id) === AgencyRole::Principal],
            'billed' => $pricing->billableAgents($agency),
            'agents' => $agents->map(function (User $u) use ($sites, $storefront, $scheme): array {
                /** @var AgentSite|null $site */
                $site = $sites->get($u->id);

                return [
                    'user_id' => $u->id, 'name' => $u->name, 'site_id' => $site?->id,
                    'status' => $site === null ? 'none' : ($site->published ? 'live' : 'draft'),
                    'url' => $site !== null && $storefront !== null ? $scheme.'://'.$storefront->host().$site->path() : null,
                    'completeness' => $site !== null ? $this->publishing->completeness($site)['percent'] : 0,
                ];
            })->values(),
            'waiting' => $waiting->map(function (SitePage $p): array {
                $site = SiteBuilder::agentSite($p->site);

                return ['id' => $p->id, 'title' => $p->title, 'agent' => $site?->user?->name, 'first' => $site !== null && ! $site->published,
                    'requested_at' => $p->review_requested_at?->toIso8601String(), 'preview' => "/agency/agent-websites/pages/{$p->id}/preview"];
            })->values(),
        ]);
    }

    public function rules(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['lock' => ['required', Rule::in(array_keys(AgentSitePublishing::LOCKS))], 'approval' => ['required', 'boolean']]);
        $agency = $this->agency();
        $old = ['lock' => $agency->agent_site_lock, 'approval' => $agency->agent_site_approval];
        $agency->forceFill(['agent_site_lock' => $data['lock'], 'agent_site_approval' => (bool) $data['approval']])->save();
        $audit->log('agent_sites.rules', $agency, $old, $data, $this->user($request));

        return back()->with('status', 'Saved.');
    }

    public function preview(SitePage $page, SitePages $pages, CurrentStorefront $current): Response
    {
        $agency = $this->agency();
        $this->publishing->siteOf($agency, $page);
        $storefront = Storefront::query()->where('agency_id', $agency->id)->firstOrFail();
        $current->set($storefront);

        return $pages->render($page, $page->draft, preview: true, storefront: $storefront);
    }

    public function approve(Request $request, SitePage $page): RedirectResponse
    {
        $this->publishing->approve($this->agency(), $page, $this->user($request));

        return back()->with('status', 'Approved. It is live now.');
    }

    public function sendBack(Request $request, SitePage $page): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $this->publishing->sendBack($this->agency(), $page, $this->user($request), (string) $data['note']);

        return back()->with('status', 'Sent back with your note.');
    }

    public function unpublish(Request $request, int $site): RedirectResponse
    {
        $model = AgentSite::query()->where('agency_id', $this->agency()->id)->findOrFail($site);
        $this->publishing->unpublish($this->agency(), $model, $this->user($request));

        return back()->with('status', 'Taken offline. Their pages are kept.');
    }

    private function agency(): Agency
    {
        return $this->current->get() ?? abort(404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
