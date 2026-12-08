<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Studio\ListingAccess;
use App\Domain\Listing\Studio\ListingStudio;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Listing Studio screens, shared by sellers, agencies and the Soldly team. The using
 * controller finds the listing within its own scope; access is then checked per area.
 */
trait EditsListings
{
    abstract protected function find(Request $request, string $listing): Listing;

    abstract protected function area(): string;

    public function edit(Request $request, string $listing, ListingStudio $studio, ListingAccess $access): Response
    {
        $model = $this->find($request, $listing);
        $user = $this->editor($request);
        $canEdit = $access->canEdit($user, $model, $this->area());
        abort_unless($canEdit || $this->area() === 'seller', 403);

        return Inertia::render('listing/studio', [
            'area' => $this->area(),
            'base' => '/'.$this->area().'/listings/'.$model->public_id,
            'listing' => $studio->state($model),
            'canEdit' => $canEdit,
            'lockReason' => $canEdit ? null : $access->sellerLockReason($model),
        ]);
    }

    /** Autosave: only the fields that changed. */
    public function update(Request $request, string $listing, ListingStudio $studio, ListingAccess $access): JsonResponse
    {
        $model = $this->find($request, $listing);
        $user = $this->editor($request);
        abort_unless($access->canEdit($user, $model, $this->area()), 403, 'This listing cannot be changed right now.');

        $before = $studio->state($model)['sections'];
        $studio->save($model, $request->all(), $user);
        $state = $studio->state($model->refresh());

        return response()->json([
            'saved_at' => now()->toIso8601String(),
            'listing' => $state,
            'form_changed' => $before !== $state['sections'],
        ]);
    }

    private function editor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
