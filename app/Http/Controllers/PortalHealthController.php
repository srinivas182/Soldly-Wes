<?php

namespace App\Http\Controllers;

use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Syndication\PortalHealth;
use Inertia\Inertia;
use Inertia\Response;

/** How sending to every portal is going (Sprint 31.5), for the agency and for the Soldly team. */
class PortalHealthController extends Controller
{
    public function __construct(private readonly PortalHealth $health) {}

    public function agency(CurrentAgency $current): Response
    {
        $agency = $current->get();
        abort_if($agency === null, 404);

        return Inertia::render('portal-health', ['area' => 'agency', ...$this->health->forAgency($agency), 'soldly' => null]);
    }

    public function admin(): Response
    {
        return Inertia::render('portal-health', ['area' => 'admin', ...$this->health->overview()]);
    }
}
