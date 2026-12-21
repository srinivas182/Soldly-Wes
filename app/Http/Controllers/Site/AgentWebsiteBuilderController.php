<?php

namespace App\Http\Controllers\Site;

use App\Domain\Agency\Models\Agency;
use App\Domain\Network\AgentSites;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Network\NetworkMembers;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Site\AgentSitePublishing;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\SitePages;
use App\Domain\Site\Templates\AgentTemplates;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Response;

/**
 * Every agent's own website in the drag-and-drop builder (Sprint 33.2): the same screens and
 * engine as the agency's, reaching only this agent's site, within the agency's brand lock, with
 * publishing approved by a principal when the agency asks for that.
 */
class AgentWebsiteBuilderController extends WebsiteBuilderController
{
    public static function routes(): void
    {
        Route::prefix('website-builder')->name('website-builder.')->group(function () {
            Route::get('/', [self::class, 'index'])->name('index');
            Route::post('pages', [self::class, 'store'])->name('pages.store');
            Route::get('pages/{page}', [self::class, 'edit'])->whereNumber('page')->name('pages.edit');
            Route::put('pages/{page}', [self::class, 'update'])->whereNumber('page')->name('pages.update');
            Route::post('pages/{page}/publish', [self::class, 'publish'])->whereNumber('page')->name('pages.publish');
            Route::post('pages/{page}/discard', [self::class, 'discard'])->whereNumber('page')->name('pages.discard');
            Route::post('pages/{page}/versions/{version}/restore', [self::class, 'restore'])->whereNumber(['page', 'version'])->name('pages.restore');
            Route::delete('pages/{page}', [self::class, 'destroy'])->whereNumber('page')->name('pages.destroy');
            Route::get('pages/{page}/preview', [self::class, 'preview'])->whereNumber('page')->name('pages.preview');
            Route::post('images', [self::class, 'image'])->middleware('throttle:60,1')->name('images');
            Route::post('pages/{page}/ai/draft', [self::class, 'aiDraft'])->whereNumber('page')->middleware('throttle:10,1')->name('pages.ai.draft');
            Route::post('pages/{page}/ai/rewrite', [self::class, 'aiRewrite'])->whereNumber('page')->middleware('throttle:30,1')->name('pages.ai.rewrite');
            Route::post('pages/{page}/review', [self::class, 'review'])->whereNumber('page')->middleware('throttle:30,1')->name('pages.review');
            // Sprint 51.8: the agent's own templates.
            Route::get('templates/{template}/preview', [self::class, 'previewTemplate'])->where('template', '[a-z]+')->name('templates.preview');
            Route::post('templates/{template}/apply', [self::class, 'applyTemplate'])->where('template', '[a-z]+')->middleware('throttle:10,1')->name('templates.apply');
        });
    }

    protected function sites(Request $request): array
    {
        [$site, $storefront] = $this->agentSite($request);
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $url = $site->domain !== null && $site->domain_status === 'active' ? $scheme.'://'.$site->domain : $scheme.'://'.$storefront->host().$site->path();

        return ['me' => ['label' => 'Your website ('.preg_replace('#^https?://#', '', $url).')', 'site' => SiteBuilder::forAgent($site), 'storefront' => $storefront, 'url' => $url]];
    }

    protected function base(): string
    {
        return '/agent/website-builder';
    }

    protected function shell(): string
    {
        return 'agent';
    }

    protected function related(string $key): array
    {
        return [['label' => 'Your photo, headline, suburbs, video and own domain', 'href' => '/agent/website']];
    }

    public function index(Request $request): Response
    {
        [$site] = $this->agentSite($request);
        $agency = $this->agency();
        $publishing = app(AgentSitePublishing::class);

        return parent::index($request)->with('templates', array_map(fn (array $t) => [...$t, 'pages' => ['Home'], 'allowed' => true], AgentTemplates::rows()))
            ->with('agentSite', [
                'published' => $site->published,
                'lock' => $agency->agent_site_lock,
                'lock_label' => AgentSitePublishing::LOCKS[$agency->agent_site_lock] ?? '',
                'approval' => $agency->agent_site_approval && ! $publishing->canApprove($this->user($request), $agency->id),
                'completeness' => $publishing->completeness($site),
            ]);
    }

    public function edit(Request $request, SitePage $page): Response
    {
        $this->own($request, $page);
        $agency = $this->agency();

        return parent::edit($request, $page)->with('agentReview', [
            'approval' => $agency->agent_site_approval && ! app(AgentSitePublishing::class)->canApprove($this->user($request), $agency->id),
            'lock' => $agency->agent_site_lock,
            'requested_at' => $page->review_requested_at?->toIso8601String(),
            'note' => $page->review_note,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$site] = $this->agentSite($request);
        app(AgentSitePublishing::class)->assertCanAddPage($this->agency(), SiteBuilder::forAgent($site));

        return parent::store($request);
    }

    public function update(Request $request, SitePage $page): RedirectResponse
    {
        $this->own($request, $page);
        app(AgentSitePublishing::class)->assertEdit($this->agency(), $page, array_values((array) $request->input('sections', [])), $request->has('look') ? (string) $request->input('look', '') : null);
        if (! $request->boolean('publish')) {
            return parent::update($request, $page);
        }
        $request->merge(['publish' => false]);
        parent::update($request, $page); // save the draft first

        return $this->publish($request, $page->fresh() ?? $page);
    }

    public function publish(Request $request, SitePage $page): RedirectResponse
    {
        [$site] = $this->agentSite($request);
        $this->own($request, $page);
        $result = app(AgentSitePublishing::class)->publish($this->agency(), $site, $page, $this->user($request));

        return back()->with('status', $result === 'published' ? 'page-published' : 'review-requested');
    }

    public function destroy(Request $request, SitePage $page): RedirectResponse
    {
        $this->own($request, $page);
        app(AgentSitePublishing::class)->assertCanDelete($this->agency());

        return parent::destroy($request, $page);
    }

    public function preview(Request $request, SitePage $page, SitePages $pages, CurrentStorefront $current): Response
    {
        $this->own($request, $page);

        return parent::preview($request, $page, $pages, $current);
    }

    /** @return array{0: AgentSite, 1: Storefront} */
    private function agentSite(Request $request): array
    {
        $agency = $this->agency();
        $user = $this->user($request);
        $role = $user->roleIn($agency->id);
        $network = app(NetworkMembers::class)->memberFor($user, $agency->id);
        abort_if($role === null && $network === null, 404);
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();
        abort_if($storefront === null, 404, 'Your agency hasn’t set up its website yet.');
        // Network members' sites start live, as before; everyone else's starts as a draft until approved (Sprint 33.2).
        $site = app(AgentSites::class)->ensure($agency->id, $user, published: $network !== null);

        return [$site, $storefront];
    }

    private function own(Request $request, SitePage $page): void
    {
        [$site] = $this->agentSite($request);
        abort_unless($page->site === SiteBuilder::forAgent($site), 404);
    }

    private function agency(): Agency
    {
        return app(CurrentAgency::class)->get() ?? abort(404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Sprint 51.8: see an agent template with this agent's photo, rating, homes and reviews before using it. */
    public function previewTemplate(Request $request, string $template, SitePages $pages, CurrentStorefront $current): Response
    {
        [$site, $storefront] = $this->agentSite($request);
        $current->set($storefront);
        ['title' => $title, 'look' => $look, 'sections' => $sections] = app(AgentTemplates::class)->home($site, $template);
        $page = new SitePage(['site' => SiteBuilder::forAgent($site), 'slug' => '', 'title' => $title]);

        return $pages->render($page, ['sections' => $sections, 'seo' => ['title' => $title, 'description' => ''], 'look' => $look], preview: true, storefront: $storefront);
    }

    /** Sprint 51.8: put an agent template in the home page draft; the agent edits and publishes it in the builder. */
    public function applyTemplate(Request $request, string $template): RedirectResponse
    {
        [$site] = $this->agentSite($request);
        app(AgentTemplates::class)->apply($site, $template, $this->user($request));

        return back()->with('status', 'Template added to your home page as a draft. Check it, then publish.');
    }
}
