<?php

namespace App\Domain\Site\Templates;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\Sections;
use App\Domain\Site\SiteLooks;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Page limits and ready-made websites by tier (Sprint 30.7).
 *
 * A template is a set of pages already written for a real estate agency, with the agency's own
 * name, about text, phone and email filled in. Applying one never touches what visitors see: every
 * page arrives as a draft to check and publish. Pages count against the tier's page limit; moving
 * to a smaller tier never deletes pages, it only stops new ones.
 */
class SiteTemplates
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** The tier of the agency that owns a site; null for Soldly's own sites. */
    public function plan(?Storefront $storefront): ?AgencyPlan
    {
        return $storefront !== null && ! $storefront->is_house ? $storefront->agency?->subscription?->plan : null;
    }

    public function pageLimit(?Storefront $storefront): ?int
    {
        return $this->plan($storefront)?->page_limit;
    }

    public function pagesUsed(string $site): int
    {
        return SitePage::query()->where('site', $site)->count();
    }

    /**
     * @throws ValidationException
     */
    public function assertRoom(string $site, ?Storefront $storefront, int $adding = 1): void
    {
        $limit = $this->pageLimit($storefront);
        if ($limit !== null && $this->pagesUsed($site) + $adding > $limit) {
            $plan = $this->plan($storefront);
            throw ValidationException::withMessages([
                'slug' => "Your {$plan?->name} plan includes {$limit} pages and you have {$this->pagesUsed($site)}. Delete a page you don't need, or change plan in Billing for more.",
            ]);
        }
    }

    /**
     * Templates for a site, each saying whether this tier can use it.
     *
     * @return Collection<int, array{key: string, name: string, description: string, pages: list<string>, allowed: bool}>
     */
    public function forSite(?Storefront $storefront): Collection
    {
        $allowed = $this->plan($storefront)?->allowed_templates;

        return SiteTemplate::query()->where('active', true)->ordered()->get()->map(fn (SiteTemplate $t) => [
            'key' => $t->key,
            'name' => $t->name,
            'description' => $t->description,
            'pages' => array_map(fn (array $p) => (string) $p['title'], $t->pages),
            'allowed' => $allowed === null || in_array($t->key, $allowed, true),
        ]);
    }

    /**
     * Apply a template as drafts: the home page's draft is replaced, other pages are made or have
     * their draft replaced. Nothing is published.
     *
     * @return int pages drafted
     *
     * @throws ValidationException
     */
    public function apply(string $site, ?Storefront $storefront, string $key, User $by): int
    {
        $template = SiteTemplate::query()->where('key', $key)->where('active', true)->first();
        $entry = $this->forSite($storefront)->firstWhere('key', $key);
        if ($template === null || $entry === null) {
            throw ValidationException::withMessages(['template' => 'That template is no longer offered.']);
        }
        if (! $entry['allowed']) {
            throw ValidationException::withMessages(['template' => "{$template->name} isn't included in your plan. Change plan in Billing to use it."]);
        }
        if ($storefront === null) {
            throw ValidationException::withMessages(['template' => 'Templates are for storefront websites.']);
        }

        $existing = SitePage::query()->where('site', $site)->pluck('slug')->all();
        $new = count(array_filter($template->pages, fn (array $p) => ! in_array((string) $p['slug'], $existing, true)));
        $this->assertRoom($site, $storefront, $new);
        $tokens = $this->tokens($storefront);

        DB::transaction(function () use ($template, $site, $tokens, $by): void {
            foreach ($template->pages as $p) {
                $sections = Sections::clean($this->fill($p['sections'], $tokens), $site);
                $slug = (string) $p['slug'];
                $page = SitePage::query()->firstOrNew(['site' => $site, 'slug' => $slug]);
                $look = SiteLooks::valid($p['look'] ?? $template->key);
                $draft = ['sections' => $sections, 'seo' => $page->exists ? ($page->draft['seo'] ?? ['title' => '', 'description' => '']) : ['title' => '', 'description' => ''], ...($look !== '' ? ['look' => $look] : [])];
                $page->forceFill([
                    'title' => $page->exists ? $page->title : (string) $p['title'],
                    'draft' => $draft,
                    'in_menu' => $page->exists ? $page->in_menu : $p['in_menu'],
                    'updated_by' => $by->id,
                ])->save();
            }
        });
        $this->audit->log('site.template_applied', $storefront, [], ['template' => $key, 'site' => $site], $by);

        return count($template->pages);
    }

    /**
     * The template's home page with this agency's details, for "Preview".
     *
     * @return array{title: string, sections: list<array<string, mixed>>}
     */
    public function previewHome(string $site, ?Storefront $storefront, string $key): array
    {
        $template = SiteTemplate::query()->where('key', $key)->where('active', true)->firstOrFail();
        $home = collect($template->pages)->firstWhere('slug', '') ?? $template->pages[0];
        $tokens = $storefront !== null ? $this->tokens($storefront) : ['{agency}' => 'Your agency', '{about}' => '', '{phone}' => '', '{email}' => ''];

        return ['title' => "{$template->name} template", 'sections' => Sections::clean($this->fill($home['sections'], $tokens), $site)];
    }

    /**
     * HQ: keep the pages of a site as a new template for agencies.
     *
     * @throws ValidationException
     */
    public function saveFromSite(string $site, string $name, string $description, User $by): SiteTemplate
    {
        $pages = SitePage::query()->where('site', $site)->orderByRaw("slug = '' desc")->orderBy('title')->get();
        if ($pages->isEmpty()) {
            throw ValidationException::withMessages(['name' => 'This site has no pages to keep.']);
        }
        $base = Str::limit(Str::slug($name), 34, '') ?: 'template';
        $key = $base;
        for ($n = 2; SiteTemplate::query()->where('key', $key)->exists(); $n++) {
            $key = $base.'-'.$n;
        }
        $template = SiteTemplate::query()->create([
            'key' => $key, 'name' => $name, 'description' => $description, 'builtin' => false, 'active' => true,
            'sort_order' => (int) SiteTemplate::query()->max('sort_order') + 1,
            'pages' => $pages->map(fn (SitePage $p) => ['title' => $p->title, 'slug' => $p->slug, 'in_menu' => $p->in_menu, 'sections' => $p->draft['sections'] ?? [], 'look' => SiteLooks::valid($p->draft['look'] ?? null)])->values()->all(),
        ]);
        $this->audit->log('site.template_saved', $template, [], ['site' => $site], $by);

        return $template;
    }

    /**
     * @return array<string, string>
     */
    private function tokens(Storefront $storefront): array
    {
        $agency = $storefront->agency;

        return [
            '{agency}' => (string) ($agency->name ?? $storefront->name),
            '{about}' => Str::limit(trim((string) $storefront->about), 1200, ''),
            '{phone}' => (string) ($agency->phone ?? ''),
            '{email}' => (string) ($agency->email ?? ''),
        ];
    }

    /**
     * @param  array<mixed>  $sections
     * @param  array<string, string>  $tokens
     * @return array<mixed>
     */
    private function fill(array $sections, array $tokens): array
    {
        array_walk_recursive($sections, function (mixed &$value) use ($tokens): void {
            if (is_string($value)) {
                $value = trim(preg_replace('/[ \t]{2,}/', ' ', strtr($value, $tokens)) ?? $value);
            }
        });

        return $sections;
    }

    /**
     * The six ready-made websites (Sprint 30.7b): each with its own design (SiteLooks), its own layout,
     * professional photos and complete wording an agency only needs to edit. Every figure comes from
     * live sections; the words are general and use the agency's own details.
     *
     * @return list<array{key: string, name: string, description: string, pages: list<array{title: string, slug: string, in_menu: bool, sections: list<array<string, mixed>>, look?: string}>}>
     */
    public static function builtins(): array
    {
        return TemplateLibrary::all();
    }
}
