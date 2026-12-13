<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Mailbox\Mailboxes;
use App\Domain\Mailbox\MailboxFailed;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/** Connect the agent's own Gmail or Microsoft 365 (Sprint 33.6). */
class MailboxController extends Controller
{
    public function __construct(private readonly Mailboxes $mailboxes, private readonly CurrentAgency $current) {}

    public static function routes(): void
    {
        Route::get('mailbox/{provider}/connect', [self::class, 'connect'])->where('provider', 'google|microsoft')->middleware('throttle:10,1')->name('mailbox.connect');
        Route::get('mailbox/{provider}/callback', [self::class, 'callback'])->where('provider', 'google|microsoft')->name('mailbox.callback');
        Route::delete('mailbox', [self::class, 'destroy'])->name('mailbox.destroy');
        Route::put('mailbox/send-from', [self::class, 'sendFrom'])->name('mailbox.send-from');
        Route::post('contact-emails/{email}/private', [self::class, 'private'])->whereNumber('email')->name('mailbox.private');
    }

    public function connect(Request $request, string $provider): RedirectResponse
    {
        $agencyId = $this->current->id() ?? abort(404);
        $p = $this->mailboxes->provider($provider);
        if (! $p->configured()) {
            return back()->with('status', $p->label().' is available soon.');
        }
        $state = Str::random(40);
        $request->session()->put('mailbox_state', ['state' => $state, 'provider' => $provider, 'agency' => $agencyId, 'back' => url()->previous('/agent')]);

        return redirect()->away($p->authUrl($state, url("/mailbox/{$provider}/callback")));
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $saved = (array) $request->session()->pull('mailbox_state', []);
        $back = (string) ($saved['back'] ?? '/agent');
        if (($saved['state'] ?? null) === null || ! hash_equals((string) $saved['state'], (string) $request->query('state', '')) || ($saved['provider'] ?? '') !== $provider) {
            return redirect($back)->with('status', 'That didn’t work. Try connecting your mailbox again.');
        }
        $user = $this->authUser($request);
        $agencyId = (int) ($saved['agency'] ?? 0);
        if ($request->query('error') !== null || ! is_string($request->query('code')) || $user->roleIn($agencyId) === null) {
            return redirect($back)->with('status', 'Your mailbox wasn’t connected.');
        }
        $p = $this->mailboxes->provider($provider);
        try {
            $tokens = $p->exchange((string) $request->query('code'), url("/mailbox/{$provider}/callback"));
        } catch (MailboxFailed $e) {
            return redirect($back)->with('status', $e->getMessage());
        }
        $this->mailboxes->sync($this->mailboxes->connect($agencyId, $user, $provider, $tokens));

        return redirect($back)->with('status', $p->label().' connected. Emails with people in your contacts now show on their timeline, and your inbox replies go from your own address.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $connection = $this->mailboxes->forUser($this->current->id() ?? abort(404), $this->authUser($request)->id);
        if ($connection !== null) {
            $this->mailboxes->disconnect($connection, $this->authUser($request));
        }

        return back()->with('status', 'Mailbox disconnected. '.Brand::name().' no longer reads it or sends from it.');
    }

    public function sendFrom(Request $request): RedirectResponse
    {
        $data = $request->validate(['send_from' => ['required', 'boolean']]);
        $connection = $this->mailboxes->forUser($this->current->id() ?? abort(404), $this->authUser($request)->id) ?? abort(404);
        $connection->forceFill(['send_from' => (bool) $data['send_from']])->save();

        return back()->with('status', $connection->send_from ? 'Inbox replies go from your own address.' : 'Inbox replies go from '.Brand::name().'’s address.');
    }

    public function private(Request $request, int $email): RedirectResponse
    {
        $data = $request->validate(['private' => ['required', 'boolean']]);
        $this->mailboxes->setPrivate($this->authUser($request), $email, (bool) $data['private']);

        return back()->with('status', $data['private'] ? 'Private: only you see this thread.' : 'The thread shows on the timeline for your team again.');
    }
}
