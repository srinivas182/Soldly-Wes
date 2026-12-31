<?php

namespace App\Domain\Voice;

/** Twilio's call instructions (TwiML), with SoldSolo's Australian voice (Sprint 16.2). */
class Twiml
{
    public static function say(string $text, bool $hangup = false): string
    {
        return self::wrap(self::speak($text).($hangup ? '<Hangup/>' : ''));
    }

    /** Says something, then listens for the caller's answer. */
    public static function gather(string $text, string $action): string
    {
        $language = (string) config('messaging.voice.language', 'en-AU');

        return self::wrap('<Gather input="speech" language="'.$language.'" speechTimeout="auto" speechModel="phone_call" action="'.self::e($action).'" method="POST">'
            .self::speak($text).'</Gather>'.self::speak('Sorry, I didn\'t hear anything. Goodbye.').'<Hangup/>');
    }

    /** Asks the caller to key in the listing's 4-digit code (the shared number). */
    public static function code(string $text, string $action): string
    {
        return self::wrap('<Gather input="dtmf" numDigits="4" timeout="8" action="'.self::e($action).'" method="POST">'.self::speak($text).'</Gather>'
            .self::speak('Sorry, I didn\'t get a code. Goodbye.').'<Hangup/>');
    }

    /** Puts the call through, showing the line's own number to the person answering. */
    public static function dial(string $before, string $to, string $callerId, string $noAnswer): string
    {
        return self::wrap(self::speak($before).'<Dial callerId="'.self::e($callerId).'" timeout="20" answerOnBridge="true"><Number>'.self::e($to).'</Number></Dial>'.self::speak($noAnswer).'<Hangup/>');
    }

    /**
     * Sprint 71.5: tries the seller's mobile, showing the private number. The seller hears the whisper first and
     * presses 1; if they don't, Twilio asks $after what to do (the AI answers).
     */
    public static function forward(string $to, string $callerId, string $whisperUrl, string $after): string
    {
        return self::wrap('<Dial callerId="'.self::e($callerId).'" timeout="20" answerOnBridge="true" action="'.self::e($after).'" method="POST">'
            .'<Number url="'.self::e($whisperUrl).'" method="POST">'.self::e($to).'</Number></Dial>');
    }

    /** What the seller hears when they answer: press 1 to take the call. Anything else ends their leg. */
    public static function whisper(string $text, string $action): string
    {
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
        return '<Say voice="'.self::e((string) config('messaging.voice.voice', 'Polly.Olivia-Neural')).'" language="'.self::e((string) config('messaging.voice.language', 'en-AU')).'">'.self::e($text).'</Say>';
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
