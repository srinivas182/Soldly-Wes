<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Buyer\MatchedBuyerCounter;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketing\Seo\SuburbPages;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Sell privately in <suburb>" on Soldly's own storefront, with the suburb median (when there
 * is one) and how many buyers are looking. Indexed only when there is real content.
 */
class SuburbPageController extends Controller
{
    public function __invoke(string $state, string $slug, CurrentStorefront $storefront, SuburbPages $pages, Seo $seo): Response
    {
        abort_unless($storefront->get()?->is_house === true, 404);

        $suburb = Suburb::query()->where('state', strtoupper($state))->where('slug', $slug)->firstOrFail();
        $house = $pages->latestMedian($suburb);
        $unit = $pages->latestMedian($suburb, 'unit');
        $buyers = $pages->buyersLooking($suburb);
        $guide = config('content.guides.'.$suburb->state);

        $answer = "Yes, you can sell your home privately in {$suburb->name}. Get a free price estimate, see how many buyers are looking nearby, and list on realestate.com.au and Domain for a fixed price with no commission. A local agent can help with any step if you want.";

        $seo->set([
            'title' => "Sell privately in {$suburb->name} {$suburb->state} {$suburb->postcode}",
            'description' => $answer,
            'indexable' => $pages->isIndexable($suburb),
            'canonical' => $pages->path($suburb),
        ])->addBreadcrumbs([
            ['name' => 'Home', 'path' => '/'],
            ['name' => $suburb->state, 'path' => '/guides/selling-privately-in-'.strtolower($suburb->state)],
            ['name' => $suburb->name, 'path' => $pages->path($suburb)],
        ]);

        $median = fn ($m) => $m === null ? null : [
            'price' => $m->median_price,
            'sales' => $m->sales_count,
            'period_end' => $m->period_end->toDateString(),
            'source' => $m->source,
            'source_url' => $m->source_url,
        ];

        return Inertia::render('storefront/suburb', [
            'suburb' => ['id' => $suburb->id, 'name' => $suburb->name, 'state' => $suburb->state, 'postcode' => $suburb->postcode],
            'answer' => $answer,
            'medians' => ['house' => $median($house), 'unit' => $median($unit)],
            'buyers' => $buyers >= MatchedBuyerCounter::THRESHOLD ? $buyers : null,
            'threshold' => MatchedBuyerCounter::THRESHOLD,
            'guide' => is_array($guide) ? ['name' => $guide['name'], 'answer' => $guide['answer'], 'path' => '/guides/selling-privately-in-'.strtolower($suburb->state)] : null,
        ]);
    }
}
