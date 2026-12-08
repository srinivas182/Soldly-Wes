<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Marketing\Models\AgencyPlan;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Soldly for agencies: the landing page on the platform domain (mockup 08).
 */
class HomeController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('platform/home', [
            'plans' => AgencyPlan::query()->active()->ordered()->get()->map->toPublicArray()->values(),
        ]);
    }
}
