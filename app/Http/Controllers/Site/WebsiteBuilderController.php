<?php

namespace App\Http\Controllers\Site;

use App\Domain\Brand\Fonts;
use App\Domain\Site\Ai\PageAi;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\Models\SitePageVersion;
use App\Domain\Site\Sections;
use App\Domain\Site\SectionTypes;
use App\Domain\Site\SiteBuilder;
use App\Domain\Site\SitePages;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The website builder screens (Sprint 19.4). This controller serves the super admin, who edits
 * SoldSolo's own site ("platform") and SoldSolo's storefront ("house"). Agencies use a subclass
 * that only reaches their own storefront (Sprint 19.5).
 */
class WebsiteBuilderController extends Controller
{
    public function __construct(protected readonly SiteBuilder $builder) {}

    /**
     * The sites this person may edit: key => [label, site key, storefront or null, public address].
     *
     * @return array<string, array{label: string, site: string, storefront: Storefront|null, url: string}>
     */
    protected function sites(Request $request): array
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $sites = ['platform' => ['label' => 'SoldSolo for agencies ('.config('soldly.domains.platform').')', 'site' => SiteBuilder::platform(), 'storefront' => null, 'url' => $scheme.'://'.config('soldly.domains.platform')]];
        $house = Storefront::query()->where('is_house', true)->first();
        if ($house !== null) {
            $sites['house'] = ['label' => 'SoldSolo for sellers ('.$house->host().')', 'site' => SiteBuilder::forStorefront($house), 'storefront' => $house, 'url' => $scheme.'://'.$house->host()];
        }

        return $sites;
    }

    /** Where these screens live. */
    protected function base(): string
    {
        return '/admin/website';
    }

    protected function shell(): string
    {
        return 'admin';
    }

    /**
     * Related screens shown beside the builder for a site.
     *
     * @return list<array{label: string, href: string}>
     */
    protected function related(string $key): array
    {
        return $key === 'house' ? [['label' => 'Storefront branding, team and about', 'href' => '/admin/storefront']] : [];
    }

    /** @return array{label: string, site: string, storefront: Storefront|null, url: string, key: string} */
    private function current(Request $request): array
    {
        $sites = $this->sites($request);
        $key = (string) $request->query('site', (string) array_key_first($sites));
        abort_unless(isset($sites[$key]), 404);

        return [...$sites[$key], 'key' => $key];
    }

    /** @return array{label: string, site: string, storefront: Storefront|null, url: string, key: string} */
    private function siteOf(Request $request, SitePage $page): array
    {
        foreach ($this->sites($request) as $key => $site) {
            if ($site['site'] === $page->site) {
                return [...$site, 'key' => $key];
            }
        }
        abort(404);
    }

    public function index(Request $request): Response
    {
        $site = $this->current($request);
        /** @var User $user */
        $user = $request->user();
        $this->builder->home($site['site'], $user);
        $settings = $this->builder->settings($site['site']);

        return Inertia::render('website/index', [
            'base' => $this->base(),
            'shell' => $this->shell(),
            'sites' => array_map(fn (array $s) => $s['label'], $this->sites($request)),
            'site' => ['key' => $site['key'], 'label' => $site['label'], 'url' => $site['url']],
            'related' => $this->related($site['key']),
            // Storefronts take their logo, colours and fonts from their brand settings.
            'themeEditable' => $site['storefront'] === null,
            'pages' => $this->builder->pages($site['site'])->map(fn (SitePage $p) => [
                'id' => $p->id, 'title' => $p->title, 'path' => $p->path(), 'home' => $p->isHome(), 'in_menu' => $p->in_menu,
                'status' => $p->published === null ? 'draft' : ($p->hasUnpublishedChanges() ? 'changes' : 'live'),
                'published_at' => $p->published_at?->toIso8601String(), 'updated_at' => $p->updated_at?->toIso8601String(),
            ])->values(),
            'settings' => [
                'draft' => $settings->draft,
                'live' => $settings->published !== null && $settings->published === $settings->draft,
                'published_at' => $settings->published_at?->toIso8601String(),
                'preview' => $this->builder->liveTheme($site['site'], draft: true),
            ],
            'fonts' => array_map(fn (array $f) => $f['label'], Fonts::LIST),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $site = $this->current($request);
        $data = $request->validate(['title' => ['required', 'string', 'max:160'], 'slug' => ['nullable', 'string', 'max:120']]);
        /** @var User $user */
        $user = $request->user();
        $page = $this->builder->create($site['site'], $data['title'], (string) ($data['slug'] ?? ''), $user);

        return redirect($this->base().'/pages/'.$page->id);
    }

    public function edit(Request $request, SitePage $page): Response
    {
        $site = $this->siteOf($request, $page);

        return Inertia::render('website/edit', [
            'base' => $this->base(),
            'shell' => $this->shell(),
            'site' => ['key' => $site['key'], 'label' => $site['label'], 'url' => $site['url']],
            'page' => [
                'id' => $page->id, 'title' => $page->title, 'slug' => $page->slug, 'path' => $page->path(), 'home' => $page->isHome(), 'in_menu' => $page->in_menu,
                'sections' => $page->draft['sections'], 'seo' => $page->draft['seo'],
                'status' => $page->published === null ? 'draft' : ($page->hasUnpublishedChanges() ? 'changes' : 'live'),
                'published_at' => $page->published_at?->toIso8601String(),
            ],
            'types' => SectionTypes::forSite($page->site),
            // AI draft, rewrite and review (Sprint 30.6).
            'ai' => [
                'available' => app(PageAi::class)->available(),
                'used' => app(PageAi::class)->used($page->site),
                'allowance' => app(PageAi::class)->allowance($site['storefront']),
                'pageTypes' => PageAi::PAGE_TYPES,
                'rewrites' => PageAi::REWRITES,
            ],
            'versions' => $page->versions()->with('publisher:id,name')->limit(SiteBuilder::HISTORY)->get()->map(fn (SitePageVersion $v) => [
                'id' => $v->id, 'at' => $v->created_at?->toIso8601String(), 'by' => $v->publisher?->name,
            ])->values(),
        ]);
    }

    public function update(Request $request, SitePage $page): RedirectResponse
    {
        $this->siteOf($request, $page);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'sections' => ['present', 'array'],
            'seo' => ['nullable', 'array'],
            'in_menu' => ['boolean'],
            'publish' => ['boolean'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $this->builder->saveDraft($page, $data['title'], $data['sections'], $data['seo'] ?? [], (bool) ($data['in_menu'] ?? false), $user);
        if ($request->boolean('publish')) {
            $this->assertPublishable($request, $page);
            $this->builder->publish($page, $user);

            return back()->with('status', 'page-published');
        }

        return back()->with('status', 'draft-saved');
    }

    public function publish(Request $request, SitePage $page): RedirectResponse
    {
        $this->siteOf($request, $page);
        $this->assertPublishable($request, $page);
        /** @var User $user */
        $user = $request->user();
        $this->builder->publish($page, $user);

        return back()->with('status', 'page-published');
    }

    public function discard(Request $request, SitePage $page): RedirectResponse
    {
        $this->siteOf($request, $page);
        /** @var User $user */
        $user = $request->user();
        $this->builder->discard($page, $user);

        return back()->with('status', 'draft-discarded');
    }

    public function unpublish(Request $request, SitePage $page): RedirectResponse
    {
        $this->siteOf($request, $page);
        /** @var User $user */
        $user = $request->user();
        $this->builder->unpublish($page, $user);

        return back()->with('status', 'page-unpublished');
    }

    public function restore(Request $request, SitePage $page, SitePageVersion $version): RedirectResponse
    {
        $this->siteOf($request, $page);
        /** @var User $user */
        $user = $request->user();
        $this->builder->restore($page, $version, $user);

        return back()->with('status', 'version-restored');
    }

    public function destroy(Request $request, SitePage $page): RedirectResponse
    {
        $site = $this->siteOf($request, $page);
        /** @var User $user */
        $user = $request->user();
        $this->builder->delete($page, $user);

        return redirect($this->base().'?site='.$site['key'])->with('status', 'page-deleted');
    }

    /** The draft, shown as visitors would see it (inside the editor's preview frame). */
    /** Sprint 30.6: a draft page from a page type and a few notes. Nothing is saved or published. */
    public function aiDraft(Request $request, SitePage $page, PageAi $ai): JsonResponse
    {
        $site = $this->siteOf($request, $page);
        $data = $request->validate([
            'page_type' => ['required', Rule::in(array_keys(PageAi::PAGE_TYPES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        /** @var User $user */
        $user = $request->user();

        return response()->json(['sections' => $ai->draft($page->site, $site['storefront'], (string) $data['page_type'], (string) ($data['notes'] ?? ''), $user), 'used' => $ai->used($page->site)]);
    }

    /** Sprint 30.6: one piece of text rewritten. */
    public function aiRewrite(Request $request, SitePage $page, PageAi $ai): JsonResponse
    {
        $site = $this->siteOf($request, $page);
        $data = $request->validate([
            'text' => ['required', 'string', 'max:8000'],
            'how' => ['required', Rule::in(array_keys(PageAi::REWRITES))],
            'max' => ['required', 'integer', 'min:20', 'max:8000'],
        ]);
        /** @var User $user */
        $user = $request->user();

        return response()->json(['text' => $ai->rewrite($page->site, $site['storefront'], (string) $data['text'], (string) $data['how'], (int) $data['max'], $user), 'used' => $ai->used($page->site)]);
    }

    /** Sprint 30.6: the checks before publishing, with an AI read when asked. */
    public function review(Request $request, SitePage $page, PageAi $ai): JsonResponse
    {
        $site = $this->siteOf($request, $page);
        $data = $request->validate(['sections' => ['present', 'array'], 'ai' => ['boolean']]);
        $sections = Sections::clean((array) $data['sections'], $page->site);
        /** @var User $user */
        $user = $request->user();

        return response()->json(['findings' => $ai->review($page->site, $site['storefront'], $sections, $request->boolean('ai'), $user), 'used' => $ai->used($page->site)]);
    }

    /**
     * Only the legal items stop a page going live (Sprint 30.6).
     *
     * @throws ValidationException
     */
    private function assertPublishable(Request $request, SitePage $page): void
    {
        $blocking = app(PageAi::class)->legal($this->siteOf($request, $page)['storefront']);
        if ($blocking !== []) {
            throw ValidationException::withMessages(['publish' => $blocking[0]['message']]);
        }
    }

    public function preview(Request $request, SitePage $page, SitePages $pages, CurrentStorefront $current): Response
    {
        $site = $this->siteOf($request, $page);
        $current->set($site['storefront']);

        return $pages->render($page, $page->draft, preview: true, storefront: $site['storefront']);
    }

    public function settings(Request $request): RedirectResponse
    {
        $site = $this->current($request);
        $request->validate([
            'theme' => ['array'],
            'menus' => ['array'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico', 'max:512'],
            'publish' => ['boolean'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $storefront = $site['storefront'] !== null;
        $logo = $storefront ? null : $request->file('logo');
        $favicon = $storefront ? null : $request->file('favicon');
        // On a storefront only the menus change; the brand settings own the look.
        $theme = $storefront ? (array) ($this->builder->settings($site['site'])->draft['theme'] ?? []) : (array) $request->input('theme', []);
        $this->builder->saveSettings($site['site'], $theme, (array) $request->input('menus', []), $logo instanceof UploadedFile ? $logo : null, $favicon instanceof UploadedFile ? $favicon : null, $user);
        if ($request->boolean('publish')) {
            $this->builder->publishSettings($site['site'], $user);

            return back()->with('status', 'settings-published');
        }

        return back()->with('status', 'settings-saved');
    }

    public function image(Request $request): JsonResponse
    {
        $site = $this->current($request);
        $request->validate(['image' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000']]);

        $file = $request->file('image');
        abort_unless($file instanceof UploadedFile, 422);

        return response()->json(['url' => $this->builder->image($site['site'], $file)]);
    }
}
