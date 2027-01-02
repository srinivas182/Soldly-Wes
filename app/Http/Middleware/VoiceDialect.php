<?php

namespace App\Http\Middleware;

use App\Domain\Voice\Twiml;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sprint 73.1: answers a provider's webhook in its own call language (TwiML or Plivo XML), then resets. */
class VoiceDialect
{
    public function handle(Request $request, Closure $next, string $dialect = Twiml::TWILIO): Response
    {
        Twiml::use($dialect);
        try {
            return $next($request);
        } finally {
            Twiml::use(Twiml::TWILIO);
        }
    }
}
