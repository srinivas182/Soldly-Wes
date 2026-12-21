<?php

namespace App\Domain\Site\Templates;

use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * A new agency's website from the template they picked at sign-up (Sprint 51.6): every page of the template,
 * filled in with the agency's name, published straight away so their address shows a finished site. They change
 * anything in the website builder, or pick another template, later.
 */
class WebsiteStarter
{
    public function __construct(private readonly SiteTemplates $templates, private readonly SiteBuilder $builder) {}

    /** Returns the pages published; none when the template isn't offered on their plan. */
    public function start(Storefront $storefront, string $template, User $by): int
    {
        $site = SiteBuilder::forStorefront($storefront);
        try {
            $this->templates->apply($site, $storefront, $template, $by);
        } catch (ValidationException) {
            return 0; // not on this plan or no longer offered: they keep the standard site and can pick one later
        }

        $pages = SitePage::query()->where('site', $site)->get();
        foreach ($pages as $page) {
            $this->builder->publishAs($page, $by);
        }

        return $pages->count();
    }
}
