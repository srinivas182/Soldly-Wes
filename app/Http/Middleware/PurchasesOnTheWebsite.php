<?php

namespace App\Http\Middleware;

use App\Support\Brand;
use App\Support\NativeApp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprint 15B.3: nothing is bought inside the phone app. Apple and Google only allow purchases in an
 * app through their own payment systems, so plans, packages, credits, add-ons and orders are
 * bought on the website. Inside the app these requests go back to the page with a plain note and
 * no link (store rules also forbid steering to an outside purchase). On the website nothing changes.
 */
class PurchasesOnTheWebsite
{
    /** Route names (shell patterns) that buy something. */
    public const ROUTES = [
        'seller.checkout',
        'seller.orders.pay',
        'packages.store',
        '*.billing.checkout',
        '*.billing.plan',
        '*.billing.sre-feed',
        '*.ai-credits.top-up',
        '*.marketing.library.buy',
        '*.website.addons.buy',
        '*.website.requests.pay',
        '*.campaigns.letterbox',
        '*.listings.sre-order',
        'network.finish.pay',
        'sre-payments.pay',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || ! NativeApp::is($request) || ! self::isPurchase($request->route()?->getName())) {
            return $next($request);
        }
        $note = 'Purchases aren’t made in the app. Sign in to '.Brand::name().' on the website to do this.';
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $note], 403);
        }

        return back(303)->with('status', $note);
    }

    public static function isPurchase(?string $name): bool
    {
        if ($name === null) {
            return false;
        }
        foreach (self::ROUTES as $pattern) {
            if (fnmatch($pattern, $name)) {
                return true;
            }
        }

        return false;
    }
}
