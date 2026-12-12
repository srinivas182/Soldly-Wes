<?php

namespace App\Http\Controllers;

use App\Domain\Esign\Envelopes;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Inspection\MobileVerification;
use App\Domain\Vault\Vault;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A signer's page: confirm their mobile with a code, open and read the document, agree to sign
 * electronically and sign (typed or drawn), or decline. No account is needed.
 */
class SigningController extends Controller
{
    public function __construct(private readonly Envelopes $envelopes, private readonly Vault $vault) {}

    public static function routes(): void
    {
        $token = '[A-Za-z0-9]{40}';
        Route::get('sign/{token}', [self::class, 'show'])->where('token', $token)->middleware('throttle:60,1')->name('sign.show');
        Route::post('sign/{token}/code', [self::class, 'code'])->where('token', $token)->middleware('throttle:public-forms')->name('sign.code');
        Route::post('sign/{token}/verify', [self::class, 'verify'])->where('token', $token)->middleware('throttle:30,1')->name('sign.verify');
        Route::get('sign/{token}/document.pdf', [self::class, 'document'])->where('token', $token)->middleware('throttle:60,1')->name('sign.document');
        Route::post('sign/{token}', [self::class, 'sign'])->where('token', $token)->middleware('throttle:30,1')->name('sign.sign');
        Route::post('sign/{token}/decline', [self::class, 'decline'])->where('token', $token)->middleware('throttle:10,1')->name('sign.decline');
        Route::get('sign/{token}/signed.pdf', [self::class, 'signed'])->where('token', $token)->middleware('throttle:30,1')->name('sign.signed');
    }

    public function show(Request $request, string $token): Response
    {
        $signer = $this->signer($token);
        $envelope = $signer->envelope;
        $this->envelopes->opened($signer, $request->ip());
        $verified = $this->verified($request, $signer);

        return Inertia::render('sign/show', [
            'token' => $token,
            'title' => $envelope->title,
            'address' => $envelope->listing->displayAddress(),
            'name' => $signer->name,
            'role' => $signer->roleLabel(),
            'mobile' => '••• ••• '.substr($signer->mobile, -3),
            'verified' => $verified,
            'status' => $envelope->status,
            'signed_at' => $signer->signed_at?->toIso8601String(),
            'declined' => $signer->declined_at !== null,
            'turn' => $this->envelopes->isTurn($signer),
            'viewed' => $signer->viewed_at !== null,
            'consent' => (string) config('esign.consent'),
            'kind' => $envelope->kind,
            'initial_pages' => $envelope->initial_pages,
            'signers' => $verified ? $envelope->signers()->get()->map(fn (EnvelopeSigner $s) => [
                'name' => $s->name, 'role' => $s->roleLabel(), 'signed' => $s->signed_at !== null, 'me' => $s->id === $signer->id,
            ])->values() : [],
            'signed_copy' => $envelope->status === 'completed',
        ]);
    }

    public function code(string $token, MobileVerification $verification): RedirectResponse
    {
        $signer = $this->signer($token);
        $via = $verification->send($signer->mobile, $signer->email);

        return back()->with('status', $via === 'sms' ? 'We have texted a code to your mobile.' : 'We have emailed you a code.');
    }

    public function verify(Request $request, string $token, MobileVerification $verification): RedirectResponse
    {
        $signer = $this->signer($token);
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        if (! $verification->check($signer->mobile, (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $request->session()->put($this->key($signer), true);
        $this->envelopes->mobileVerified($signer, $request->ip());

        return back();
    }

    /** The document to read, shown in the browser's own PDF viewer. */
    public function document(Request $request, string $token): HttpResponse
    {
        $signer = $this->verifiedSigner($request, $token);
        $this->envelopes->viewed($signer, $request->ip());

        return response($this->vault->read($signer->envelope->version), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Vault::fileName($signer->envelope->version).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function sign(Request $request, string $token): RedirectResponse
    {
        $signer = $this->verifiedSigner($request, $token);
        $data = $request->validate([
            'consent' => ['accepted'],
            'type' => ['required', Rule::in(['typed', 'drawn'])],
            'text' => ['nullable', 'string', 'max:190'],
            'image' => ['nullable', 'string', 'max:200000'],
        ], ['consent.accepted' => 'Tick the box to agree to sign electronically.']);
        $this->envelopes->sign($signer, ['type' => (string) $data['type'], 'text' => $data['text'] ?? null, 'image' => $data['image'] ?? null], $request->ip(), $request->userAgent());
        $done = $signer->envelope()->value('status') === 'completed';

        // One line that fits: the last signer gets the signed copy now (Sprint 24.3).
        return back()->with('status', $done ? 'Signed. Everyone has signed: download the signed copy below.' : 'Signed. We have emailed you, and will send the signed copy once everyone has signed.');
    }

    public function decline(Request $request, string $token): RedirectResponse
    {
        $signer = $this->verifiedSigner($request, $token);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], ['reason.required' => 'Tell them why, in a few words.']);
        $this->envelopes->decline($signer, (string) $data['reason'], $request->ip());

        return back()->with('status', 'You declined to sign. We have let them know.');
    }

    public function signed(Request $request, string $token): HttpResponse
    {
        $signer = $this->verifiedSigner($request, $token);
        $version = $signer->envelope->signedVersion;
        abort_if($version === null, 404);

        return response($this->vault->read($version), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Vault::fileName($version).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function signer(string $token): EnvelopeSigner
    {
        $signer = EnvelopeSigner::findByToken($token);
        abort_if($signer === null, 404);

        return $signer;
    }

    private function verifiedSigner(Request $request, string $token): EnvelopeSigner
    {
        $signer = $this->signer($token);
        abort_unless($this->verified($request, $signer), 403, 'Open your link and enter the code first.');

        return $signer;
    }

    private function verified(Request $request, EnvelopeSigner $signer): bool
    {
        return $request->session()->get($this->key($signer)) === true;
    }

    private function key(EnvelopeSigner $signer): string
    {
        return 'sign.verified.'.$signer->id;
    }
}
