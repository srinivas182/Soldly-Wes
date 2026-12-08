<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Listing\Review\ListingReview;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Concerns\ReviewsListings;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;

/** The agency approves listings from its own storefront. */
class ApprovalController extends Controller
{
    use ReviewsListings;

    public function __construct(private readonly CurrentAgency $current) {}

    /**
     * @return Builder<ListingReview>
     */
    protected function reviews(): Builder
    {
        $id = $this->agencyId();
        abort_if($id === null, 403);

        return ListingReview::query()->where('agency_id', $id);
    }

    protected function area(): string
    {
        return 'agency';
    }

    protected function agencyId(): ?int
    {
        return $this->current->id();
    }
}
