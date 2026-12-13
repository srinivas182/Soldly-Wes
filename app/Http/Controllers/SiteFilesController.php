<?php

namespace App\Http\Controllers;

use App\Domain\Demo\Demo;
use App\Domain\Marketing\Seo\SiteIdentity;
use App\Domain\Marketing\Seo\Sitemap;
use App\Domain\Storefront\CurrentStorefront;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * robots.txt, sitemap.xml and llms.txt, generated per host so each site (SoldSolo for agencies,
 * SoldSolo's own storefront, every agency storefront) describes itself.
 */
class SiteFilesController extends Controller
{
    /** Answer-engine crawlers allowed explicitly (SEO and AEO standard, rule 5). */
    private const ANSWER_ENGINES = ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'ClaudeBot', 'Claude-SearchBot', 'Google-Extended', 'Applebot-Extended', 'Bingbot'];

    private const PRIVATE_PATHS = ['/admin', '/agency', '/agent', '/seller', '/buyer', '/dashboard', '/settings', '/login', '/register', '/estimate/', '/track/', '/buyer-alerts/', '/address-suggestions', '/suburb-suggestions', '/email/'];

    public function robots(Request $request): Response
    {
        if (Demo::enabled()) { // the demo site stays out of search engines (Sprint 14.6)
            return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $lines = [];
        foreach (['*', ...self::ANSWER_ENGINES] as $agent) {
            $lines[] = "User-agent: {$agent}";
            $lines[] = 'Allow: /';
            foreach (self::PRIVATE_PATHS as $path) {
                $lines[] = "Disallow: {$path}";
            }
            $lines[] = '';
        }
        $lines[] = 'Sitemap: '.$request->getSchemeAndHttpHost().'/sitemap.xml';

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(Sitemap $sitemap): Response
    {
        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach ($sitemap->entries() as $entry) {
            $xml[] = '  <url><loc>'.e($entry['loc']).'</loc><lastmod>'.$entry['lastmod'].'</lastmod></url>';
        }
        $xml[] = '</urlset>';

        return response(implode("\n", $xml)."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function llms(Request $request, SiteIdentity $identity, Sitemap $sitemap, CurrentStorefront $storefront): Response
    {
        $base = $request->getSchemeAndHttpHost();
        $lines = ["# {$identity->name()}", '', '> '.$identity->description(), ''];

        if ($storefront->has()) {
            $lines[] = 'Owners can get a free price estimate, see how many buyers are looking, and start a draft listing for free. Listings are published to realestate.com.au and Domain through a licensed agency. Prices include GST; there is no commission.';
        } else {
            $lines[] = Brand::name().' is an Australian property site: homes for sale and rent from local agencies and private sellers in one search, every way to sell side by side (privately, with an agent\'s help, or with an agent), and a directory of local agents with free appraisal requests. Agencies run their own branded sites and CRM on '.Brand::name().'. '.Brand::name().' is a marketing and listing partner of socialrealestate.ai. Data is stored in Australia.';
        }

        $lines[] = '';
        $lines[] = '## Key pages';
        $lines[] = '';
        foreach ($sitemap->entries() as $entry) {
            $lines[] = '- ['.$entry['title'].']('.$entry['loc'].')';
        }
        $lines[] = '';
        $lines[] = "Sitemap: {$base}/sitemap.xml";

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
