<?php

namespace App\Http\Controllers\Agency\Concerns;

use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Http\Request;

/** The current agency's own storefront, for back-office controllers. */
trait AgencyStorefront
{
    protected function storefront(): Storefront
    {
        $storefront = app(CurrentAgency::class)->get()?->storefront;
        abort_if($storefront === null, 404, 'Your agency does not have a storefront yet.');

        return $storefront;
    }

    protected function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
