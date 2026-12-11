<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Emails the SoldSolo team when something breaks on the live site (Sprint 22.3), so problems are
 * found before customers report them. Each distinct error is sent at most once an hour. The email
 * holds the error, where it happened and the page address, never form contents or passwords.
 */
class ErrorAlerts
{
    /** Ordinary refusals: not errors. */
    private const IGNORE = [
        HttpExceptionInterface::class, ValidationException::class, AuthenticationException::class,
        AuthorizationException::class, ModelNotFoundException::class, TokenMismatchException::class,
    ];

    public static function report(Throwable $e, string $kind = 'Error', ?string $where = null): void
    {
        $to = config('soldly.alerts.email') ?: config('soldly.contact.support_email');
        if (! config('soldly.alerts.enabled') || ! is_string($to) || $to === '') {
            return;
        }
        foreach (self::IGNORE as $class) {
            if ($e instanceof $class) {
                return;
            }
        }

        try {
            $key = 'alerts:'.sha1($e::class.'|'.$e->getFile().'|'.$e->getLine());
            if (! Cache::add($key, 1, 3600)) {
                return; // already sent this hour
            }
            $request = app()->runningInConsole() ? null : request();
            $user = $request?->user();
            $where ??= $request !== null ? $request->method().' '.$request->fullUrl() : 'background work';
            $frames = array_slice(array_map(fn (array $f) => ($f['file'] ?? '?').':'.($f['line'] ?? '?'), $e->getTrace()), 0, 6);
            $body = implode("\n", [
                $kind.' on '.config('app.name').' ('.config('app.url').')',
                'When: '.now()->timezone('Australia/Sydney')->format('j M Y, g:i:s a T'),
                'Where: '.$where,
                'Signed in as user: '.($user !== null ? (string) $user->getAuthIdentifier() : 'nobody'),
                '',
                $e::class.': '.mb_substr($e->getMessage(), 0, 500),
                'At '.$e->getFile().':'.$e->getLine(),
                '',
                'Called from:',
                ...$frames,
                '',
                'Further copies of this error are not emailed for an hour. Full details are in the app log on the server.',
            ]);
            Mail::raw($body, fn ($m) => $m->to($to)->subject('['.config('app.name').'] '.$kind.': '.mb_substr(class_basename($e).': '.$e->getMessage(), 0, 120)));
        } catch (Throwable) {
            // Alerts must never break the page or job that failed.
        }
    }
}
