<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Leads\AppraisalMatches;
use App\Domain\Leads\Models\AppraisalMatch;
use App\Domain\Leads\Models\AppraisalMatchAgent;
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
    }

    public function index(Request $request): Response
    {
        $user = $this->authUser($request);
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
        ]);
    }

    public function accept(Request $request, int $offer, AppraisalMatches $matches): RedirectResponse
    {
        $model = AppraisalMatchAgent::query()->findOrFail($offer);
        $result = $matches->accept($model, $this->authUser($request));

        return back()->with('status', $result === 'accepted' ? 'appraisal-accepted' : 'appraisal-taken');
    }

    public function decline(Request $request, int $offer, AppraisalMatches $matches): RedirectResponse
    {
        $matches->decline(AppraisalMatchAgent::query()->findOrFail($offer), $this->authUser($request));

        return back()->with('status', 'appraisal-declined');
    }
}
