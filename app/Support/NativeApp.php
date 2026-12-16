<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Sprint 15B.1: the phone app opens the live site and adds "SoldlyApp/<version>" to the browser's
 * user agent (mobile/capacitor.config.ts). Pages use this to behave as an app: purchases go to the
 * website (15B.3) and push uses the phone's own notifications (15B.2).
 */
final class NativeApp
{
    public const MARKER = 'SoldlyApp/';

    public static function is(?Request $request = null): bool
    {
        $agent = (string) ($request ?? request())->userAgent();

        return str_contains($agent, self::MARKER);
    }

    /** 'ios', 'android' or null (not the app, or a phone we don't recognise). */
    public static function platform(?Request $request = null): ?string
    {
        $request ??= request();
        if (! self::is($request)) {
            return null;
        }
        $agent = (string) $request->userAgent();

        return match (true) {
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'ios',
            str_contains($agent, 'Android') => 'android',
            default => null,
        };
    }
}
