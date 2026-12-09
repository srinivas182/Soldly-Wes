<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Leads\SellerLeads;
use App\Domain\Shared\Consent\ConsentRecorder;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Valuation\Models\PriceEstimate;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\HumanVerified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Ask us for an appraisal" on an agency's own storefront (Sprint 11.1): a seller lead for the agency. */
class AppraisalRequestController extends Controller
{
    public function __invoke(Request $request, PriceEstimate $estimate, CurrentStorefront $storefront, SellerLeads $leads, ConsentRecorder $consents): RedirectResponse
    {
        $current = $storefront->get();
        abort_unless($current !== null && ! $current->is_house && $current->agency_id !== null && $estimate->storefront_id === $current->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'message' => ['nullable', 'string', 'max:1000'],
            'consent' => ['accepted'],
            'cf-turnstile-response' => [new HumanVerified($request->ip())],
        ], ['consent.accepted' => 'Tick the box so the agency can contact you.']);
        $user = $request->user() instanceof User ? $request->user() : null;
        $consents->record('appraisal_request', 'storefront_estimate', $request, $user?->id, mb_strtolower((string) $data['email']));
        $agency = $current->agency;
        abort_if($agency === null, 404);
        $leads->appraisalRequest($agency, $estimate, ['name' => (string) $data['name'], 'email' => (string) $data['email'], 'phone' => $data['phone'] ?? null, 'message' => $data['message'] ?? null], $user);

        return back()->with('status', 'appraisal-requested');
    }
}
