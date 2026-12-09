<?php

namespace App\Http\Controllers;

use App\Domain\Inspection\MobileVerification;
use App\Domain\Vault\Disclosure;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Vault\Models\DocumentShare;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The buyer's side of tracked sharing: their private link, opened with a code to their mobile,
 * listing every document given to them, with stamped downloads and one button to confirm they
 * received them.
 */
class DisclosurePublicController extends Controller
{
    public function __construct(private readonly Disclosure $disclosure) {}

    public static function routes(): void
    {
        $token = '[A-Za-z0-9]{40}';
        Route::get('disclosure/{token}', [self::class, 'show'])->where('token', $token)->middleware('throttle:60,1')->name('disclosure.show');
        Route::post('disclosure/{token}/code', [self::class, 'code'])->where('token', $token)->middleware('throttle:public-forms')->name('disclosure.code');
        Route::post('disclosure/{token}/verify', [self::class, 'verify'])->where('token', $token)->middleware('throttle:10,1')->name('disclosure.verify');
        Route::get('disclosure/{token}/documents/{share}', [self::class, 'download'])->where('token', $token)->whereNumber('share')->middleware('throttle:60,1')->name('disclosure.download');
        Route::post('disclosure/{token}/acknowledge', [self::class, 'acknowledge'])->where('token', $token)->middleware('throttle:10,1')->name('disclosure.acknowledge');
    }

    public function show(Request $request, string $token): Response
    {
        $link = $this->link($token);
        $verified = $this->verified($request, $link);
        $shares = $verified ? DocumentShare::query()->with(['document', 'version'])->where('disclosure_link_id', $link->id)->orderByDesc('id')->get() : collect();

        return Inertia::render('disclosure/show', [
            'token' => $token,
            'address' => $link->listing->displayAddress(),
            'name' => $link->name,
            'mobile' => '••• ••• '.substr($link->mobile, -3),
            'verified' => $verified,
            'documents' => $shares->map(fn (DocumentShare $s) => [
                'id' => $s->id,
                'title' => $s->document->title,
                'kind' => $s->document->kindLabel(),
                'version' => $s->version->version,
                'given_at' => $s->given_at->toIso8601String(),
                'downloaded_at' => $s->downloaded_at?->toIso8601String(),
                'acknowledged_at' => $s->acknowledged_at?->toIso8601String(),
                'superseded' => $s->superseded_at !== null,
                'sha256' => $s->version->sha256,
            ])->values(),
            'to_acknowledge' => $shares->filter(fn (DocumentShare $s) => $s->superseded_at === null && $s->acknowledged_at === null)->count(),
            'state' => strtoupper((string) $link->listing->state),
        ]);
    }

    public function code(Request $request, string $token, MobileVerification $verification): RedirectResponse
    {
        $link = $this->link($token);
        $via = $verification->send($link->mobile, $link->email);

        return back()->with('status', $via === 'sms' ? 'We have texted a code to your mobile.' : 'We have emailed you a code.');
    }

    public function verify(Request $request, string $token, MobileVerification $verification): RedirectResponse
    {
        $link = $this->link($token);
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        if (! $verification->check($link->mobile, (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $request->session()->put($this->key($link), true);
        $this->disclosure->opened($link);

        return back();
    }

    public function download(Request $request, string $token, int $share): HttpResponse
    {
        $link = $this->link($token);
        abort_unless($this->verified($request, $link), 403, 'Open your link and enter the code first.');
        $row = DocumentShare::query()->where('disclosure_link_id', $link->id)->findOrFail($share);
        $copy = $this->disclosure->copy($row);

        return response($copy['bytes'], 200, [
            'Content-Type' => $copy['mime'],
            'Content-Disposition' => 'attachment; filename="'.$copy['name'].'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function acknowledge(Request $request, string $token): RedirectResponse
    {
        $link = $this->link($token);
        abort_unless($this->verified($request, $link), 403);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm you have received the documents.']);
        $count = $this->disclosure->acknowledge($link, $request->ip(), $request->userAgent());

        return back()->with('status', $count > 0 ? 'Thanks. The seller can see you have received the documents.' : 'You have already confirmed these documents.');
    }

    private function link(string $token): DisclosureLink
    {
        $link = DisclosureLink::findByToken($token);
        abort_if($link === null || ! $link->usable(), 404);

        return $link;
    }

    private function verified(Request $request, DisclosureLink $link): bool
    {
        return $request->session()->get($this->key($link)) === true;
    }

    private function key(DisclosureLink $link): string
    {
        return 'disclosure.verified.'.$link->id;
    }
}
