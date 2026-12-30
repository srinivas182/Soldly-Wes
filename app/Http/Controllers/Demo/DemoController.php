<?php

namespace App\Http\Controllers\Demo;

use App\Domain\Agency\Models\AgencyMembership;
use App\Domain\Ai\AiClients;
use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\StripeEventRouter;
use App\Domain\Demo\Demo;
use App\Domain\Demo\Models\DemoMessage;
use App\Domain\Identity\TwoFactor\TestTwoFactorCode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrentAgency;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The demo site's own pages (Sprint 14.6): one-click sign-in for each role, "Messages sent", and a
 * stand-in for Stripe's payment page. Every route answers 404 unless demo mode is on.
 */
class DemoController extends Controller
{
    /** Who each button signs in as, and where they land. */
    public const ROLES = [
        'seller' => ['email' => 'kate@seller.soldly.test', 'home' => '/seller', 'label' => 'Private seller', 'name' => 'Kate Wilson'],
        'buyer' => ['email' => 'mia@buyer.soldly.test', 'home' => '/buyer', 'label' => 'Buyer', 'name' => 'Mia Lopez'],
        'agent' => ['email' => 'sam@northbank.soldly.test', 'home' => '/agent', 'label' => 'Sales agent', 'name' => 'Sam Reid'],
        'principal' => ['email' => 'jess@northbank.soldly.test', 'home' => '/agency', 'label' => 'Agency principal', 'name' => 'Jess Morgan'],
        'agency_admin' => ['email' => 'olivia@northbank.soldly.test', 'home' => '/agency', 'label' => 'Agency admin', 'name' => 'Olivia Chen'], // Sprint 48.8
    ];

    public static function routes(): void
    {
        Route::prefix('demo')->name('demo.')->middleware('throttle:60,1')->group(function () {
            Route::post('sign-in', [self::class, 'signIn'])->name('sign-in');
            Route::get('messages', [self::class, 'messages'])->name('messages');
            Route::get('messages/{message}/email', [self::class, 'email'])->whereNumber('message')->name('messages.email');
            Route::get('checkout/{session}', [self::class, 'checkout'])->where('session', '[A-Za-z0-9_]+')->name('checkout');
            Route::post('checkout/{session}', [self::class, 'pay'])->where('session', '[A-Za-z0-9_]+')->name('checkout.pay');
        });
    }

    /** @return array<string, mixed>|null for the shared Inertia props */
    public static function shared(): ?array
    {
        if (! Demo::enabled()) {
            return null;
        }
        $reset = now('Australia/Sydney')->setTime(3, 0);

        return [
            'roles' => array_map(fn (array $r) => ['label' => $r['label'], 'name' => $r['name']], self::ROLES),
            // The fixed code for mobile checks on the demo site (Sprint 70.11, retest set 3): testers have no Australian mobile.
            'mobile_code' => TestTwoFactorCode::code(),
            'ai_samples' => ! AiClients::real(), // Sprint 61.1 (QA v13): Claude counts as real AI too, not only Bedrock
            'resets_at' => config('soldly.demo.nightly_reset', true) ? ($reset->isPast() ? $reset->addDay() : $reset)->toIso8601String() : null, // null when the nightly reset is paused (Sprint 29.2)
        ];
    }

    public function signIn(Request $request): SymfonyResponse
    {
        $this->demoOnly();
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(self::ROLES))]]);
        $role = self::ROLES[$data['role']];
        $user = User::query()->where('email', $role['email'])->first();
        if ($user === null) {
            return back()->with('error', 'The demo is being rebuilt. Try again in a minute.');
        }
        Auth::login($user);
        $request->session()->regenerate();
        $agency = AgencyMembership::query()->where('user_id', $user->id)->value('agency_id');
        if ($agency !== null) {
            $request->session()->put(SetCurrentAgency::SESSION_KEY, $agency);
        }

        // A full page load: the role's home can be on another address (the agency's), which a quick
        // in-page visit can't follow and showed an empty box (QA round 4).
        return $request->header('X-Inertia') !== null ? Inertia::location($role['home']) : redirect($role['home']);
    }

    public function messages(Request $request): Response
    {
        $this->demoOnly();
        $kind = $request->string('kind')->toString();
        $query = DemoMessage::query()->latest('id');
        if (array_key_exists($kind, DemoMessage::KINDS)) {
            $query->where('kind', $kind);
        }
        $page = $query->paginate(30)->withQueryString();

        return Inertia::render('demo/messages', [
            'kinds' => DemoMessage::KINDS,
            'kind' => array_key_exists($kind, DemoMessage::KINDS) ? $kind : null,
            'counts' => DemoMessage::query()->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind'),
            'messages' => collect($page->items())->map(fn (DemoMessage $m) => [
                'id' => $m->id, 'kind' => $m->kind, 'kind_label' => DemoMessage::KINDS[$m->kind] ?? $m->kind, 'to' => $m->to, 'subject' => $m->subject,
                'body' => $m->readableBody() !== null ? Str::limit((string) $m->readableBody(), 3000) : null, 'has_html' => is_string($m->payload['html'] ?? null), 'sent' => (bool) ($m->payload['sent'] ?? false),
                'service' => $m->host, 'at' => $m->created_at?->toIso8601String(), 'links' => $m->links(),
            ])->all(),
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** The email as the person would see it, shown in a sandboxed frame. */
    public function email(int $message): HttpResponse
    {
        $this->demoOnly();
        $html = DemoMessage::query()->where('kind', 'email')->findOrFail($message)->payload['html'] ?? null;
        abort_unless(is_string($html), 404);
        $base = '<base target="_top">';
        $html = stripos($html, '<head>') !== false ? (string) preg_replace('/<head>/i', '<head>'.$base, $html, 1) : $base.$html;

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            // No scripts; links may open the page (the confirm button), at the top of the tab (QA round 4).
            'Content-Security-Policy' => "default-src 'none'; img-src * data:; style-src 'unsafe-inline'; font-src *; sandbox allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation",
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    /** Stands in for Stripe's payment page: nothing is charged. */
    public function checkout(string $session): Response
    {
        $this->demoOnly();
        $params = $this->session($session);

        return Inertia::render('demo/checkout', [
            'session' => $session,
            'items' => array_values(array_map(fn ($item) => [
                'name' => (string) ($item['price_data']['product_data']['name'] ?? 'Payment'),
                'amount' => isset($item['price_data']['unit_amount']) ? '$'.number_format(((int) $item['price_data']['unit_amount']) / 100, 2) : null,
            ], array_filter((array) ($params['line_items'] ?? []), 'is_array'))),
            'cancel' => is_string($params['cancel_url'] ?? null) ? $params['cancel_url'] : url('/'),
        ]);
    }

    /** "Pays": tells SoldSolo the payment went through, as Stripe's webhook would, then goes back. */
    public function pay(string $session): RedirectResponse
    {
        $this->demoOnly();
        $params = $this->session($session);
        $object = [
            'id' => $session, 'object' => 'checkout.session', 'mode' => $params['mode'] ?? 'payment', 'status' => 'complete', 'payment_status' => 'paid',
            'client_reference_id' => $params['client_reference_id'] ?? null, 'metadata' => $params['metadata'] ?? [], 'payment_intent' => 'pi_'.Str::after($session, 'cs_'),
            'payment_method_types' => ['card'], 'amount_total' => array_sum(array_map(fn ($i) => (int) ($i['price_data']['unit_amount'] ?? 0) * (int) ($i['quantity'] ?? 1), array_filter((array) ($params['line_items'] ?? []), 'is_array'))),
        ];
        $event = StripeEvent::query()->create(['stripe_id' => 'evt_'.Str::lower(Str::random(20)), 'type' => 'checkout.session.completed', 'payload' => ['data' => ['object' => $object]]]);
        app(StripeEventRouter::class)->handle($event);
        $event->forceFill(['processed_at' => now()])->save();
        $success = is_string($params['success_url'] ?? null) ? str_replace('{CHECKOUT_SESSION_ID}', $session, $params['success_url']) : url('/');

        return redirect()->away($success);
    }

    /** @return array<string, mixed> what SoldSolo asked Stripe for when it opened this payment */
    private function session(string $session): array
    {
        $message = DemoMessage::query()->where('kind', 'payment')->where('path', 'like', '%/checkout/sessions')
            ->whereRaw("payload->>'_demo_id' = ?", [Str::after($session, 'cs_')])->latest('id')->first();
        abort_if($message === null, 404);

        return (array) $message->payload;
    }

    private function demoOnly(): void
    {
        abort_unless(Demo::enabled(), 404);
    }
}
