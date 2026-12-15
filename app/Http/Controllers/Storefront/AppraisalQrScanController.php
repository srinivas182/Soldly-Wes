<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Leads\AppraisalQr\AppraisalQrCode;
use App\Domain\Leads\AppraisalQr\AppraisalQrs;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Someone scanned an Appraisal QR (Sprint 45.1): count it, remember it for the visit, open the free estimate. */
class AppraisalQrScanController extends Controller
{
    public function __invoke(Request $request, string $code, CurrentStorefront $current, AppraisalQrs $qrs): RedirectResponse
    {
        $site = $current->get();
        $qr = AppraisalQrCode::query()->where('code', strtolower($code))->whereNull('archived_at')->first();
        abort_if($qr === null || $site === null || $site->agency_id !== $qr->agency_id, 404);
        $qrs->scanned($qr, $request);

        return redirect('/estimate');
    }
}
