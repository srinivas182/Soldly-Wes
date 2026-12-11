<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Marketing\Seo\Seo;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Selling privately in <state>" guides on SoldSolo's own storefront. General information, not
 * legal advice; each guide is a draft (not indexed) until it is listed as published.
 */
class GuideController extends Controller
{
    public function index(CurrentStorefront $storefront, Seo $seo): Response
    {
        $this->houseOnly($storefront);
        $published = (array) config('content.guides_published');

        $seo->set([
            'title' => 'Selling privately in Australia: state guides',
            'description' => 'How to sell your home without an agent in each Australian state and territory: contracts, disclosure and cooling-off periods.',
            'indexable' => $published !== [],
            'canonical' => '/guides',
        ]);

        return Inertia::render('storefront/guides', [
            'guides' => collect((array) config('content.guides'))->map(fn (array $g, string $state) => [
                'state' => $state,
                'name' => $g['name'],
                'slug' => 'selling-privately-in-'.strtolower($state),
                'published' => in_array($state, $published, true),
            ])->values(),
        ]);
    }

    public function show(string $state, CurrentStorefront $storefront, Seo $seo): Response
    {
        $this->houseOnly($storefront);
        $state = strtoupper($state);
        $guide = config("content.guides.{$state}");
        abort_unless(is_array($guide), 404);

        $published = in_array($state, (array) config('content.guides_published'), true);
        $reviewed = (string) config('content.guides_reviewed');
        $path = '/guides/selling-privately-in-'.strtolower($state);
        $title = "Selling privately in {$guide['name']}";

        $seo->set([
            'title' => $title,
            'description' => $guide['answer'],
            'indexable' => $published,
            'canonical' => $path,
            'type' => 'article',
            'modified' => date('Y-m-d', (int) strtotime($reviewed)),
        ])->addBreadcrumbs([
            ['name' => 'Home', 'path' => '/'],
            ['name' => 'Guides', 'path' => '/guides'],
            ['name' => $guide['name'], 'path' => $path],
        ])->addSchema([
            '@type' => 'Article',
            'headline' => $title,
            'description' => $guide['answer'],
            'dateModified' => date('Y-m-d', (int) strtotime($reviewed)),
            'inLanguage' => 'en-AU',
            'publisher' => ['@id' => $seo->url('/').'#organization'],
        ]);

        return Inertia::render('storefront/guide', [
            'state' => $state,
            'guide' => $guide,
            'published' => $published,
            'reviewed' => $reviewed,
        ]);
    }

    private function houseOnly(CurrentStorefront $storefront): void
    {
        abort_unless($storefront->get()?->is_house === true, 404);
    }
}
