<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\AgencyAppraisals;
use App\Domain\Leads\AppraisalMatches;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
use App\Domain\Leads\Models\PipelineDeal;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Appraisal requests from "match me with agents" (Sprint 29.5): open ones show the suburb, type
 * of home and timing only; accepted ones show the owner's details and link to the Pipeline.
 */
class AppraisalRequestsController extends Controller
{
    public static function routes(): void
    {
        Route::get('appraisal-requests', [self::class, 'index'])->name('appraisal-requests.index');
        Route::post('appraisal-requests/{offer}/accept', [self::class, 'accept'])->whereNumber('offer')->middleware('throttle:30,1')->name('appraisal-requests.accept');
        Route::post('appraisal-requests/{offer}/decline', [self::class, 'decline'])->whereNumber('offer')->middleware('throttle:30,1')->name('appraisal-requests.decline');
        Route::post('appraisal-requests/claim/{deal}', [self::class, 'claim'])->whereNumber('deal')->middleware('throttle:30,1')->name('appraisal-requests.claim');
    }

    public function index(Request $request, AgencyAppraisals $agencies): Response
    {
        $user = $this->authUser($request);
        $waiting = $agencies->waitingFor($user);
        $agencyNames = Agency::query()->whereIn('id', $waiting->pluck('agency_id')->unique())->pluck('name', 'id');
        $offers = AppraisalMatchAgent::query()->with(['appraisalMatch.suburb', 'agency:id,name'])->where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDays(60))->latest('id')->get();

        return Inertia::render('areas/agent/appraisal-requests', [
            'requests' => $offers->map(function (AppraisalMatchAgent $o) {
                $m = $o->appraisalMatch;
                $open = $o->status === 'offered' && $m->status === 'open';

                return [
                    'id' => $o->id,
                    'status' => $open ? 'open' : ($o->status === 'accepted' ? 'accepted' : ($o->status === 'declined' ? 'declined' : 'taken')),
                    'suburb' => $m->suburb->label(),
                    'property_type' => $m->property_type,
                    'timing' => $m->timing,
                    'places_left' => $m->placesLeft(),
                    'agency' => $o->agency->name,
                    'received' => $o->created_at?->toIso8601String(),
                    // The owner's details only once this agent has accepted.
                    'owner' => $o->status === 'accepted' ? [
                        'name' => $m->name, 'email' => $m->email, 'phone' => $m->phone, 'address' => $m->address, 'message' => $m->message,
                    ] : null,
                    'deal_url' => $o->pipeline_deal_id !== null ? '/agent/pipeline' : null,
                ];
            })->values(),
            'places' => AppraisalMatch::PLACES,
            // Sent to the agency, first to claim (Sprint 29.6): suburb and timing only until claimed.
            'toClaim' => $waiting->map(fn (PipelineDeal $d) => [
                'id' => $d->id,
                'suburb' => $d->suburb?->label() ?? 'Suburb not given',
                'property_type' => $d->property_type,
                'agency' => (string) ($agencyNames[$d->agency_id] ?? ''),
                'received' => $d->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function accept(Request $request, int $offer, AppraisalMatches $matches): RedirectResponse
    {
        $model = AppraisalMatchAgent::query()->findOrFail($offer);
        $result = $matches->accept($model, $this->authUser($request));

        return back()->with('status', $result === 'accepted' ? 'appraisal-accepted' : 'appraisal-taken');
    }

    public function claim(Request $request, int $deal, AgencyAppraisals $agencies): RedirectResponse
    {
        $won = $agencies->claim(PipelineDeal::query()->findOrFail($deal), $this->authUser($request));

        return back()->with('status', $won ? 'appraisal-claimed' : 'appraisal-taken');
    }

    public function decline(Request $request, int $offer, AppraisalMatches $matches): RedirectResponse
    {
        $matches->decline(AppraisalMatchAgent::query()->findOrFail($offer), $this->authUser($request));

        return back()->with('status', 'appraisal-declined');
    }
}
