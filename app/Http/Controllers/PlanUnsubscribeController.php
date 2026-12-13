<?php

namespace App\Http\Controllers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\Plans\PlanEnrolment;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** The unsubscribe link in a follow-up plan's email (Sprint 33.4): signed, one click, no sign-in. */
class PlanUnsubscribeController extends Controller
{
    public static function routes(): void
    {
        Route::match(['get', 'post'], 'plans/unsubscribe/{enrolment}', [self::class, 'unsubscribe'])->whereNumber('enrolment')
            ->middleware(['signed', 'throttle:30,1'])->withoutMiddleware([ValidateCsrfToken::class])->name('plans.unsubscribe'); // mail apps post one-click unsubscribes
    }

    public function unsubscribe(int $enrolment, FollowUpPlans $plans): Response
    {
        $model = PlanEnrolment::query()->with('contact')->findOrFail($enrolment);
        $plans->unsubscribe($model);

        $agency = Agency::query()->whereKey($model->agency_id)->value('name');

        return Inertia::render('campaigns/unsubscribed', ['agency' => is_string($agency) ? $agency : null]);
    }
}
