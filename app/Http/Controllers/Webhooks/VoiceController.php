<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Messaging\TwilioClient;
use App\Domain\Voice\Models\ListingPhoneLine;
use App\Domain\Voice\PhoneLines;
use App\Domain\Voice\PrivateLines;
use App\Domain\Voice\Twiml;
use App\Domain\Voice\VoiceAgent;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/** Calls to listings' AI phone lines, from Twilio (Sprint 16.2). Every request is signature-checked. */
class VoiceController extends Controller
{
    public function __construct(private readonly TwilioClient $twilio, private readonly PhoneLines $lines, private readonly VoiceAgent $agent, private readonly PrivateLines $private) {}

    public static function routes(): void
    {
        Route::middleware(['site:platform', 'throttle:600,1'])->prefix('webhooks/twilio/voice')->name('webhooks.twilio.voice')->group(function () {
            Route::post('/', [self::class, 'incoming']);
            Route::post('code', [self::class, 'code'])->name('.code');
            Route::post('lines/{line}/turn', [self::class, 'turn'])->whereNumber('line')->name('.turn');
            // Sprint 71.5: private sellers' numbers, put through to the seller first.
            Route::post('lines/{line}/whisper', [self::class, 'whisper'])->whereNumber('line')->name('.whisper');
            Route::post('lines/{line}/whisper/answer', [self::class, 'whisperAnswer'])->whereNumber('line')->name('.whisper.answer');
            Route::post('lines/{line}/after', [self::class, 'after'])->whereNumber('line')->name('.after');
            Route::post('status', [self::class, 'status'])->name('.status');
        });
    }

    public function incoming(Request $request): Response
    {
        if (! $this->valid($request)) {
            return response('', 403);
        }
        $to = (string) $request->post('To', '');
        if ($this->lines->isShared($to)) {
            return $this->xml(Twiml::code('Thanks for calling '.Brand::name().'. Please key in the four-digit code shown on the listing.', route('webhooks.twilio.voice.code')));
        }
        $line = $this->lines->findByNumber($to);

        return $this->xml($line === null ? Twiml::say('Sorry, this number isn\'t in use. Goodbye.', hangup: true) : $this->answer($line, $request));
    }

    public function whisper(Request $request, int $line): Response
    {
        if (! $this->valid($request)) {
            return response('', 403);
        }

        return $this->xml($this->private->whisper(ListingPhoneLine::query()->with('listing')->findOrFail($line)));
    }

    public function whisperAnswer(Request $request, int $line): Response
    {
        if (! $this->valid($request)) {
            return response('', 403);
        }
        ListingPhoneLine::query()->findOrFail($line);

        return $this->xml($this->private->whisperAnswer((string) $request->post('Digits', '')));
    }

    /** After trying the seller's mobile: Twilio says whether they took the call. */
    public function after(Request $request, int $line): Response
    {
        if (! $this->valid($request)) {
            return response('', 403);
        }

        return $this->xml($this->private->after(ListingPhoneLine::query()->with('listing')->findOrFail($line), (string) $request->post('DialCallStatus', ''),
            (int) $request->post('DialCallDuration', 0), (string) $request->post('From', ''), $this->sid($request), $this->agent));
    }

    /** A private seller's number tries the seller first (Sprint 71.5); every other line goes to the AI. */
    private function answer(ListingPhoneLine $line, Request $request): string
    {
        $from = (string) $request->post('From', '');

        return $this->private->isPrivate($line) ? $this->private->call($line, $from, $this->sid($request), $this->agent) : $this->agent->greet($line, $this->sid($request), $from);
    }

    public function code(Request $request): Response
    {
        if (! $this->valid($request)) {
            return response('', 403);
        }
        $line = $this->lines->findByNumber((string) $request->post('To', ''), (string) $request->post('Digits', ''));

        return $this->xml($line === null
            ? Twiml::code('Sorry, that code didn\'t match a listing. Please try again.', route('webhooks.twilio.voice.code'))
            : $this->answer($line, $request));
    }

    public function turn(Request $request, int $line): Response
    {
        if (! $this->valid($request)) {
            return response('', 403);
        }
        $model = ListingPhoneLine::query()->with('listing')->findOrFail($line);

        return $this->xml($this->agent->turn($model, $this->sid($request), (string) $request->post('From', ''), (string) $request->post('SpeechResult', '')));
    }

    /** Twilio's call status: on completion, the minutes are counted and the seller told in the inbox. */
    public function status(Request $request): Response
    {
        if (! $this->valid($request)) {
            return response('', 403);
        }
        if ((string) $request->post('CallStatus') === 'completed') {
            $to = (string) $request->post('To', '');
            $line = $this->lines->isShared($to) ? null : $this->lines->findByNumber($to);
            $line ??= ($state = cache()->get('voice:'.$this->sid($request))) !== null && is_array($state) ? ListingPhoneLine::query()->with('listing')->find((int) ($state['line'] ?? 0)) : null;
            if ($line !== null) {
                $this->agent->ended($line, $this->sid($request), (int) $request->post('CallDuration', 0));
            }
        }

        return response('', 204);
    }

    private function valid(Request $request): bool
    {
        return $this->twilio->validSignature($request->fullUrl(), $request->post(), $request->header('X-Twilio-Signature'));
    }

    private function sid(Request $request): string
    {
        return (string) preg_replace('/[^A-Za-z0-9]/', '', (string) $request->post('CallSid', ''));
    }

    private function xml(string $twiml): Response
    {
        return response($twiml, 200, ['Content-Type' => 'text/xml']);
    }
}
