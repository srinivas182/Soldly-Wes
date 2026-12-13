<?php

namespace App\Http\Controllers\Agent;

use App\Domain\AgentTools\AgentLeaving;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/** An agent's copy of the contacts they marked private, only once the principal approves (Sprint 33.9). */
class ContactExportController extends Controller
{
    public static function routes(): void
    {
        Route::post('contacts-export', [self::class, 'request'])->middleware('throttle:5,1')->name('contacts-export.request');
        Route::get('contacts-export', [self::class, 'download'])->middleware('throttle:5,1')->name('contacts-export.download');
    }

    public function request(Request $request, CurrentAgency $current, AgentLeaving $leaving): RedirectResponse
    {
        $leaving->requestExport($current->get() ?? abort(404), $this->authUser($request));

        return back()->with('status', 'Asked your principal. You’ll be able to download your private contacts once they approve.');
    }

    public function download(Request $request, CurrentAgency $current, AgentLeaving $leaving): Response
    {
        $csv = $leaving->export($current->get() ?? abort(404), $this->authUser($request));

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="my-private-contacts.csv"']);
    }
}
