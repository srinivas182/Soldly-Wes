<?php

namespace App\Http\Controllers\Site;

use App\Domain\Site\SitePages;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * Pages made with the website builder, at their own address (Sprint 19.4). Answers only when
 * no other page has the address, and only for published pages.
 */
class SitePageController extends Controller
{
    public function __invoke(Request $request, SitePages $pages): Response
    {
        $slug = trim($request->path(), '/');
        abort_unless($request->isMethod('GET') && preg_match('/^[a-z0-9-]{1,120}$/', $slug) === 1, 404);
        $page = $pages->live($request, $slug);
        abort_if($page === null || $page->published === null, 404);

        return $pages->render($page, $page->published);
    }
}
