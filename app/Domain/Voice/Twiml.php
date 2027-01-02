<?php

namespace App\Domain\Voice;

/**
 * Call instructions, with SoldSolo's Australian voice (Sprint 16.2): Twilio's TwiML, or (Sprint 73.1) Plivo's XML
 * for calls that came from Plivo. The webhook middleware sets the dialect for the request; links to the next step
 * of the call go back to the same provider.
 */
class Twiml
{
    public const TWILIO = 'twilio';

    public const PLIVO = 'plivo';

    private static string $dialect = self::TWILIO;

    public static function use(string $dialect): void
    {
        self::$dialect = $dialect === self::PLIVO ? self::PLIVO : self::TWILIO;
    }

    public static function dialect(): string
    {
        return self::$dialect;
    }

    /**
     * The link to the next step of the call, at the provider the call came from.
     *
     * @param  array<string, mixed>  $params
     */
    public static function url(string $step, array $params = []): string
    {
        return route('webhooks.'.self::$dialect.'.voice'.($step === '' ? '' : '.'.$step), $params);
    }

    public static function say(string $text, bool $hangup = false): string
    {
        return self::wrap(self::speak($text).($hangup ? '<Hangup/>' : ''));
    }

    /** Says something, then listens for the caller's answer. */
    public static function gather(string $text, string $action): string
    {
        $language = (string) config('messaging.voice.language', 'en-AU');
        $open = self::$dialect === self::PLIVO
            ? '<GetInput action="'.self::e($action).'" method="POST" inputType="speech" language="'.$language.'" speechEndTimeout="auto" executionTimeout="30" redirect="true">'
            : '<Gather input="speech" language="'.$language.'" speechTimeout="auto" speechModel="phone_call" action="'.self::e($action).'" method="POST">';

        return self::wrap($open.self::speak($text).(self::$dialect === self::PLIVO ? '</GetInput>' : '</Gather>')
            .self::speak('Sorry, I didn\'t hear anything. Goodbye.').'<Hangup/>');
    }

    /** Asks the caller to key in the listing's 4-digit code (the shared number). */
    public static function code(string $text, string $action): string
    {
        $open = self::$dialect === self::PLIVO
            ? '<GetDigits action="'.self::e($action).'" method="POST" numDigits="4" timeout="8" retries="1" redirect="true">'
            : '<Gather input="dtmf" numDigits="4" timeout="8" action="'.self::e($action).'" method="POST">';

        return self::wrap($open.self::speak($text).(self::$dialect === self::PLIVO ? '</GetDigits>' : '</Gather>')
            .self::speak('Sorry, I didn\'t get a code. Goodbye.').'<Hangup/>');
    }

    /** Puts the call through, showing the line's own number to the person answering. */
    public static function dial(string $before, string $to, string $callerId, string $noAnswer): string
    {
        $attributes = self::$dialect === self::PLIVO
            ? 'callerId="'.self::e(self::plivoNumber($callerId)).'" timeout="20" redirect="false"'
            : 'callerId="'.self::e($callerId).'" timeout="20" answerOnBridge="true"';

        return self::wrap(self::speak($before).'<Dial '.$attributes.'><Number>'.self::e(self::number($to)).'</Number></Dial>'.self::speak($noAnswer).'<Hangup/>');
    }

    /**
     * Sprint 71.5: tries the seller's mobile, showing the private number. The seller hears the whisper first and
     * presses 1; if they don't, the provider asks $after what to do (the AI answers). Plivo asks for the key itself
     * (confirmSound and confirmKey); Twilio gathers it in the whisper.
     */
    public static function forward(string $to, string $callerId, string $whisperUrl, string $after): string
    {
        if (self::$dialect === self::PLIVO) {
            return self::wrap('<Dial callerId="'.self::e(self::plivoNumber($callerId)).'" timeout="20" action="'.self::e($after).'" method="POST" redirect="true"'
                .' confirmSound="'.self::e($whisperUrl).'" confirmKey="1"><Number>'.self::e(self::plivoNumber($to)).'</Number></Dial>');
        }

        return self::wrap('<Dial callerId="'.self::e($callerId).'" timeout="20" answerOnBridge="true" action="'.self::e($after).'" method="POST">'
            .'<Number url="'.self::e($whisperUrl).'" method="POST">'.self::e($to).'</Number></Dial>');
    }

    /** What the seller hears when they answer: press 1 to take the call. Anything else ends their leg. */
    public static function whisper(string $text, string $action): string
    {
        if (self::$dialect === self::PLIVO) {
            return self::wrap(self::speak($text)); // Plivo waits for confirmKey="1" itself
        }

        return self::wrap('<Gather input="dtmf" numDigits="1" timeout="6" action="'.self::e($action).'" method="POST">'.self::speak($text).'</Gather><Hangup/>');
    }

    /** Lets the call carry on (the seller pressed 1). */
    public static function empty(): string
    {
        return self::wrap('');
    }

    public static function hangup(): string
    {
        return self::wrap('<Hangup/>');
    }

    private static function speak(string $text): string
    {
        $language = self::e((string) config('messaging.voice.language', 'en-AU'));
        if (self::$dialect === self::PLIVO) {
            return '<Speak voice="'.self::e((string) config('messaging.plivo.voice', 'Polly.Nicole')).'" language="'.$language.'">'.self::e($text).'</Speak>';
        }

        return '<Say voice="'.self::e((string) config('messaging.voice.voice', 'Polly.Olivia-Neural')).'" language="'.$language.'">'.self::e($text).'</Say>';
    }

    /** Plivo writes numbers without the plus: 61491570156. */
    public static function plivoNumber(string $number): string
    {
        return ltrim($number, '+');
    }

    private static function number(string $number): string
    {
        return self::$dialect === self::PLIVO ? self::plivoNumber($number) : $number;
    }

    private static function wrap(string $inner): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><Response>'.$inner.'</Response>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
