<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentAgency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Lets someone who belongs to several agencies choose which one they are working for.
 */
class SwitchAgencyController extends Controller
{
    public function __invoke(Request $request, Agency $agency, AuditLogger $audit): RedirectResponse
    {
        $user = $this->authUser($request);

        abort_if($user->activeMembershipFor($agency) === null, 403, 'You are not a member of this agency.');

        $request->session()->put(SetCurrentAgency::SESSION_KEY, $agency->id);
        $audit->log('agency.switched', $agency, [], ['agency_id' => $agency->id], $user);

        return back();
    }
}
