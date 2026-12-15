<?php

namespace App\Http\Controllers;

use App\Domain\Listing\Preview\ListingPreview;
use App\Domain\Listing\Preview\PreviewLink;
use App\Domain\Marketing\Seo\Seo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A shared buyer-view preview (Sprint 44.3): private, 7 days, never indexed; vendors may approve agency listings. */
class ListingPreviewController extends Controller
{
    public function __construct(private readonly ListingPreview $preview) {}

    public function show(string $token, Seo $seo): Response
    {
        $link = $this->link($token);
        $link->increment('views');
        $seo->set(['title' => 'Preview', 'indexable' => false]);
        $listing = $link->listing;

        return Inertia::render('storefront/property', [
            'listing' => $this->preview->page($listing),
            'preview' => [
                'mode' => 'shared', 'card' => $this->preview->card($listing),
                'canApprove' => $link->can_approve && $link->approved_at === null,
                'approved' => $link->approved_at !== null ? ['name' => $link->approved_name, 'at' => $link->approved_at->copy()->setTimezone('Australia/Sydney')->format('j M Y, g:ia')] : null,
                'approveUrl' => '/preview/'.$token.'/approve',
                'expires' => $link->expires_at->copy()->setTimezone('Australia/Sydney')->format('j M Y'),
            ],
        ]);
    }

    public function approve(Request $request, string $token): RedirectResponse
    {
        $link = $this->link($token);
        abort_unless($link->can_approve, 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm.']);
        $this->preview->approve($link, $data['name']);

        return back()->with('status', 'Thank you. Your agent can see you approved the listing.');
    }

    private function link(string $token): PreviewLink
    {
        $link = $this->preview->find($token);
        abort_if($link === null, 404);

        return $link;
    }
}
