<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Listing\Review\ListingReview;
use App\Http\Controllers\Concerns\ReviewsListings;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;

/** The Soldly team (with its licensed partner agency) approves listings from Soldly's own storefront. */
class ApprovalController extends Controller
{
    use ReviewsListings;

    /**
     * @return Builder<ListingReview>
     */
    protected function reviews(): Builder
    {
        return ListingReview::query()->whereNull('agency_id');
    }

    protected function area(): string
    {
        return 'admin';
    }

    protected function agencyId(): ?int
    {
        return null;
    }
}
