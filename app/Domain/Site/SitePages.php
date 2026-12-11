<?php

namespace App\Domain\Site;

use App\Domain\Marketing\Seo\Seo;
use App\Domain\Site\Models\SitePage;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shows builder pages to visitors (Sprint 19.4): which site a request is on, and the page with
 * its live figures, search-engine details and question answers.
 */
class SitePages
{
    public function __construct(
        private readonly SiteBuilder $builder,
        private readonly SectionData $data,
        private readonly CurrentStorefront $storefront,
        private readonly Seo $seo,
    ) {}

    /** The builder site for this request, or null where the builder does not apply. */
    public function siteFor(Request $request): ?string
    {
        if ($request->attributes->get('site') === 'developers' || $request->attributes->get('agent_site') !== null) {
            return null;
        }
        $storefront = $this->storefront->get();

        return $storefront !== null ? SiteBuilder::forStorefront($storefront) : SiteBuilder::platform();
    }

    public function live(Request $request, string $slug): ?SitePage
    {
        $site = $this->siteFor($request);

        return $site !== null ? $this->builder->live($site, $slug) : null;
    }

    /**
     * @param  array{sections: list<array<string, mixed>>, seo: array<string, string>}  $content
     */
    public function render(SitePage $page, array $content, bool $preview = false, ?Storefront $storefront = null): Response
    {
        $storefront ??= $this->storefront->get();
        $sections = array_values(array_filter($content['sections'], fn (array $s) => ! ($s['hidden'] ?? false)));
        $title = ($content['seo']['title'] ?? '') !== '' ? $content['seo']['title'] : $page->title;
        $meta = ['indexable' => ! $preview, 'canonical' => $page->path()];
        if (! $page->isHome() || ($content['seo']['title'] ?? '') !== '') {
            $meta['title'] = $title;
        }
        if (($content['seo']['description'] ?? '') !== '') {
            $meta['description'] = (string) $content['seo']['description'];
        }
        $this->seo->set($meta);
        $faqs = [];
        foreach ($sections as $section) {
            if ($section['type'] === 'faq') {
                foreach ($section['data']['items'] ?? [] as $item) {
                    if (($item['question'] ?? '') !== '' && ($item['answer'] ?? '') !== '') {
                        $faqs[] = ['question' => (string) $item['question'], 'answer' => (string) $item['answer']];
                    }
                }
            }
        }
        $this->seo->addFaqs($faqs);

        return Inertia::render('site/page', [
            'page' => ['title' => $title, 'slug' => $page->slug, 'home' => $page->isHome(), 'sections' => $sections],
            'live' => $this->data->for($sections, $storefront),
            'preview' => $preview,
        ]);
    }
}
