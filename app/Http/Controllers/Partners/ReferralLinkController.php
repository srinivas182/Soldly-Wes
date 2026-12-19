<?php

namespace App\Http\Controllers\Partners;

use App\Domain\Partners\Partners;
use App\Domain\Partners\PartnerSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A partner's link, soldsolo.com.au/r/CODE (Sprint 40.1): counts the click, remembers the partner, goes on. */
class ReferralLinkController extends Controller
{
    public const DEFAULT_PAGE = '/agencies/join';

    public function __invoke(Request $request, Partners $partners, PartnerSettings $settings, string $code): RedirectResponse
    {
        $to = $request->query('to');
        // Partners refer agencies, so the link opens agency sign-up unless it names another page (PART-01, 19 Dec 2026).
        $to = is_string($to) && str_starts_with($to, '/') && ! str_starts_with($to, '//') ? $to : self::DEFAULT_PAGE;
        $partner = $settings->all()['enabled'] ? $partners->byCode($code) : null;
        if ($partner === null) {
            return redirect($to);
        }
        $partners->click($partner, $request);

        // First link wins: an earlier partner's cookie is kept.
        if ($partners->byCode(is_string($request->cookie(Partners::COOKIE)) ? $request->cookie(Partners::COOKIE) : null) !== null) {
            return redirect($to);
        }

        return redirect($to)->withCookie(cookie(Partners::COOKIE, $partner->code, $settings->all()['cookie_days'] * 24 * 60, '/', null, null, true, false, 'lax'));
    }
}
