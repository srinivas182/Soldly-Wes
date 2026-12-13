<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Ads\AdCampaign;
use App\Domain\Ads\Ads;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** HQ: every ad, spend and margin, and the margin itself (Sprint 33.8, owner decision 2). */
class AdsController extends Controller
{
    public static function routes(): void
    {
        Route::get('ads', [self::class, 'index'])->name('ads.index');
        Route::put('ads/margin', [self::class, 'margin'])->name('ads.margin');
    }

    public function index(Ads $ads): Response
    {
        $rows = AdCampaign::query()->latest('id')->limit(200)->get();
        $agencies = DB::table('agencies')->whereIn('id', $rows->pluck('agency_id'))->pluck('name', 'id');

        return Inertia::render('admin/ads', [
            'margin' => $ads->margin(),
            'ready' => ['meta' => $ads->platform('meta')->configured($ads->account(0, 'meta')[1]), 'google' => $ads->platform('google')->configured($ads->account(0, 'google')[1])],
            'ads' => $rows->map(fn (AdCampaign $a) => ['id' => $a->id, 'agency' => $agencies[$a->agency_id] ?? '', 'headline' => (string) ($a->creative['headline'] ?? ''), 'status' => AdCampaign::STATUSES[$a->status] ?? $a->status,
                'test_mode' => $a->test_mode, 'account' => $a->account, 'budget' => intdiv($a->budget_cents, 100), 'spend' => intdiv((int) ($a->results['spend_cents'] ?? 0), 100),
                'margin' => intdiv($a->chargeCents((int) ($a->results['spend_cents'] ?? 0)) - (int) ($a->results['spend_cents'] ?? 0), 100), 'enquiries' => $a->enquiries, 'error' => $a->error])->values(),
            'billed' => ['spend' => intdiv((int) DB::table('ad_charges')->sum('spend_cents'), 100), 'margin' => intdiv((int) DB::table('ad_charges')->sum('margin_cents'), 100)],
        ]);
    }

    public function margin(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate(['margin' => ['required', 'numeric', 'min:0', 'max:60']]);
        $settings->set('ads.margin_percent', round((float) $data['margin'], 2));

        return back()->with('status', 'Margin saved. It applies to new ads.');
    }
}
