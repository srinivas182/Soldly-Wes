<?php

namespace App\Http\Controllers;

use App\Domain\Newsletter\Newsletters;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Newsletter opens, tracked links and one-click unsubscribe (Sprint 33.5). No sign-in. */
class NewsletterPublicController extends Controller
{
    public function __construct(private readonly Newsletters $newsletters) {}

    public static function routes(): void
    {
        Route::get('n/{token}.gif', [self::class, 'open'])->where('token', '[a-z0-9]{40}')->middleware('throttle:120,1')->name('newsletters.open');
        Route::get('n/{token}/c', [self::class, 'click'])->where('token', '[a-z0-9]{40}')->middleware(['signed', 'throttle:120,1'])->name('newsletters.click');
        Route::match(['get', 'post'], 'n/{token}/unsubscribe', [self::class, 'unsubscribe'])->where('token', '[a-z0-9]{40}')->middleware('throttle:30,1')->withoutMiddleware([ValidateCsrfToken::class])->name('newsletters.unsubscribe');
    }

    public function open(string $token): HttpResponse
    {
        $this->newsletters->opened($token);

        return response(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, private']);
    }

    public function click(Request $request, string $token): RedirectResponse
    {
        $target = (string) $request->query('u', '');
        abort_unless(preg_match('#^https?://#', $target) === 1, 404);

        return redirect()->away($this->newsletters->clicked($token, $target));
    }

    public function unsubscribe(Request $request, string $token): Response|HttpResponse
    {
        $agency = $this->newsletters->unsubscribe($token);
        if ($request->isMethod('post')) {
            return response('', 200); // mail apps' one-click unsubscribe
        }

        return Inertia::render('campaigns/unsubscribed', ['agency' => $agency]);
    }
}
