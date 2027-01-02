<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Voice\Models\ListingPhoneLine;
use App\Domain\Voice\PhoneLines;
use App\Domain\Voice\PrivateLines;
use App\Domain\Voice\Providers\PhoneProvider;
use App\Domain\Voice\Providers\PhoneProviders;
use App\Domain\Voice\Twiml;
use App\Domain\Voice\VoiceAgent;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/**
 * Calls to listings' phone lines (Sprint 16.2), from Twilio or (Sprint 73.1) Plivo. Every request is
 * signature-checked by the provider it claims to come from, and answered in that provider's call language.
 */
class VoiceController extends Controller
{
    public function __construct(private readonly PhoneProviders $providers, private readonly PhoneLines $lines, private readonly VoiceAgent $agent, private readonly PrivateLines $private) {}

    public static function routes(): void
    {
        foreach (PhoneProviders::KEYS as $key) {
            Route::middleware(['site:platform', 'throttle:600,1', 'voice.dialect:'.$key])->prefix("webhooks/{$key}/voice")->name("webhooks.{$key}.voice")
                ->group(function () use ($key): void {
                    Route::post('/', [self::class, 'incoming'])->defaults('provider', $key);
                    Route::post('code', [self::class, 'code'])->defaults('provider', $key)->name('.code');
                    Route::post('lines/{line}/turn', [self::class, 'turn'])->defaults('provider', $key)->whereNumber('line')->name('.turn');
                    // Sprint 71.5: private sellers' numbers, put through to the seller first.
                    Route::post('lines/{line}/whisper', [self::class, 'whisper'])->defaults('provider', $key)->whereNumber('line')->name('.whisper');
                    Route::post('lines/{line}/whisper/answer', [self::class, 'whisperAnswer'])->defaults('provider', $key)->whereNumber('line')->name('.whisper.answer');
                    Route::post('lines/{line}/after', [self::class, 'after'])->defaults('provider', $key)->whereNumber('line')->name('.after');
                    Route::post('status', [self::class, 'status'])->defaults('provider', $key)->name('.status');
                });
        }
    }

    public function incoming(Request $request): Response
    {
        $provider = $this->provider($request);
        if (! $provider->validSignature($request)) {
            return response('', 403);
        }
        $call = $provider->call($request);
        if ($this->providers->sharing($call['to']) !== null) {
            // Sprint 73.2: a buyer who called or texted a listing on this number before goes straight through.
            $returning = $this->private->returning($call['to'], $call['from']);
            if ($returning !== null) {
                return $this->xml($this->answer($returning, $call));
            }

            return $this->xml(Twiml::code('Thanks for calling '.Brand::name().'. Please key in the four-digit code shown on the listing.', Twiml::url('code')));
        }
        $line = $this->lines->findByNumber($call['to']);

        return $this->xml($line === null ? Twiml::say('Sorry, this number isn\'t in use. Goodbye.', hangup: true) : $this->answer($line, $call));
    }

    public function whisper(Request $request, int $line): Response
    {
        if (! $this->provider($request)->validSignature($request)) {
            return response('', 403);
        }

        return $this->xml($this->private->whisper(ListingPhoneLine::query()->with('listing')->findOrFail($line)));
    }

    public function whisperAnswer(Request $request, int $line): Response
    {
        $provider = $this->provider($request);
        if (! $provider->validSignature($request)) {
            return response('', 403);
        }
        ListingPhoneLine::query()->findOrFail($line);

        return $this->xml($this->private->whisperAnswer($provider->call($request)['digits']));
    }

    /** After trying the seller's mobile: the provider says whether they took the call. */
    public function after(Request $request, int $line): Response
    {
        $provider = $this->provider($request);
        if (! $provider->validSignature($request)) {
            return response('', 403);
        }
        $call = $provider->call($request);
        $status = $call['dial_status'];

        return $this->xml($this->private->after(ListingPhoneLine::query()->with('listing')->findOrFail($line), $status,
            $status === 'completed' ? $provider->dialSeconds($request) : 0, $call['from'], $call['sid'], $this->agent));
    }

    /**
     * A private seller's number tries the seller first (Sprint 71.5); every other line goes to the AI.
     *
     * @param  array{sid: string, from: string}  $call
     */
    private function answer(ListingPhoneLine $line, array $call): string
    {
        return $this->private->isPrivate($line) ? $this->private->call($line, $call['from'], $call['sid'], $this->agent) : $this->agent->greet($line, $call['sid'], $call['from']);
    }

    public function code(Request $request): Response
    {
        $provider = $this->provider($request);
        if (! $provider->validSignature($request)) {
            return response('', 403);
        }
        $call = $provider->call($request);
        $line = $this->lines->findByNumber($call['to'], $call['digits']);

        return $this->xml($line === null
            ? Twiml::code('Sorry, that code didn\'t match a listing. Please try again.', Twiml::url('code'))
            : $this->answer($line, $call));
    }

    public function turn(Request $request, int $line): Response
    {
        $provider = $this->provider($request);
        if (! $provider->validSignature($request)) {
            return response('', 403);
        }
        $model = ListingPhoneLine::query()->with('listing')->findOrFail($line);
        $call = $provider->call($request);

        return $this->xml($this->agent->turn($model, $call['sid'], $call['from'], $call['speech']));
    }

    /** The call's status: on completion, the minutes are counted and the seller told in the inbox. */
    public function status(Request $request): Response
    {
        $provider = $this->provider($request);
        if (! $provider->validSignature($request)) {
            return response('', 403);
        }
        $call = $provider->call($request);
        if ($call['call_status'] === 'completed') {
            $line = $this->providers->sharing($call['to']) !== null ? null : $this->lines->findByNumber($call['to']);
            $line ??= ($state = cache()->get('voice:'.$call['sid'])) !== null && is_array($state) ? ListingPhoneLine::query()->with('listing')->find((int) ($state['line'] ?? 0)) : null;
            if ($line !== null) {
                $this->agent->ended($line, $call['sid'], $call['call_seconds']);
            }
        }

        return response('', 204);
    }

    private function provider(Request $request): PhoneProvider
    {
        return $this->providers->get((string) $request->route('provider', 'twilio'));
    }

    private function xml(string $twiml): Response
    {
        return response($twiml, 200, ['Content-Type' => 'text/xml']);
    }
}
