<?php

namespace App\Domain\Demo;

use App\Domain\Demo\Models\DemoMessage;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * Guzzle middleware for every Http-facade request in demo mode (Sprint 14.6). A request to a host
 * that isn't allowed is recorded in "Messages sent" and answered with a harmless success, so
 * nothing reaches Twilio, the portals, CRMs, calendars, SES or live Stripe.
 */
class DemoHttpGuard
{
    public static function middleware(): callable
    {
        return fn (callable $handler) => function (RequestInterface $request, array $options) use ($handler) {
            $host = $request->getUri()->getHost();
            if (Demo::mayReach($request->getMethod(), $host)) {
                return $handler($request, $options);
            }

            return Create::promiseFor(self::capture($request));
        };
    }

    public static function capture(RequestInterface $request): Response
    {
        $host = $request->getUri()->getHost();
        $path = $request->getUri()->getPath();
        $raw = (string) $request->getBody();
        $request->getBody()->rewind();
        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            parse_str($raw, $form);
            $payload = $form !== [] ? $form : ($raw !== '' ? ['body' => mb_substr($raw, 0, 4000)] : []);
        }
        $kind = Demo::kind($host, $path, $payload);
        $id = 'demo_'.Str::lower(Str::random(16));
        try {
            DemoMessage::query()->create([
                'kind' => $kind,
                'to' => self::to($kind, $payload),
                'subject' => self::subject($kind, $request->getMethod(), $path, $payload),
                'body' => is_string($payload['Body'] ?? null) ? $payload['Body'] : null,
                'host' => mb_substr($host, 0, 190),
                'method' => $request->getMethod(),
                'path' => mb_substr($path, 0, 500),
                'payload' => Demo::redact(array_merge($payload, ['_demo_id' => $id])),
            ]);
        } catch (Throwable) {
            // never let recording break the page
        }

        $answer = self::answer($host, $request->getMethod(), $path, $id, $payload, $raw);
        // Reading a checkout session back gives the metadata it was created with, so the return page
        // can match it to its order or job (Sprint 24.1: Get Help cards failed in the demo).
        if (str_contains($host, 'stripe') && $request->getMethod() === 'GET' && str_contains($path, '/checkout/sessions/')) {
            $answer['metadata'] = self::sessionMetadata((string) Str::afterLast($path, '/'));
        }

        return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($answer));
    }

    /** @return array<mixed> */
    private static function sessionMetadata(string $session): array
    {
        $created = DemoMessage::query()->where('kind', 'payment')->where('method', 'POST')->where('path', 'like', '%/checkout/sessions')
            ->whereRaw("payload->>'_demo_id' = ?", [Str::after($session, 'cs_')])->latest('id')->first();
        $metadata = $created?->payload['metadata'] ?? [];

        return is_array($metadata) ? $metadata : [];
    }

    /** @param  array<mixed>  $payload */
    private static function to(string $kind, array $payload): ?string
    {
        $to = $payload['To'] ?? $payload['to'] ?? $payload['email'] ?? $payload['customer_email'] ?? null;

        return is_string($to) ? mb_substr(str_replace('whatsapp:', '', $to), 0, 255) : null;
    }

    /** @param  array<mixed>  $payload */
    private static function subject(string $kind, string $method, string $path, array $payload): string
    {
        return match ($kind) {
            'sms' => 'Text message',
            'whatsapp' => 'WhatsApp message',
            'payment' => str_contains($path, 'checkout/sessions') ? 'Card payment page opened' : 'Stripe: '.$method.' '.$path,
            'crm' => 'CRM update: '.$method.' '.$path,
            'portal' => 'Listing sent to a property portal',
            'calendar' => 'Calendar event saved',
            default => $method.' '.$path,
        };
    }

    /**
     * A believable success for the caller.
     *
     * @param  array<mixed>  $payload
     * @return array<string, mixed>
     */
    private static function answer(string $host, string $method, string $path, string $id, array $payload = [], string $raw = ''): array
    {
        if (($portal = self::portalAnswer($host, $method, $path, $id, $raw)) !== null) {
            return $portal;
        }
        if (str_contains($host, 'twilio')) {
            return ['sid' => 'SM'.Str::lower(Str::random(32)), 'status' => 'queued'];
        }
        if (str_contains($host, 'stripe')) {
            if (str_contains($path, '/checkout/sessions')) {
                $session = $method === 'GET' ? (string) Str::afterLast($path, '/') : 'cs_'.$id;

                return ['id' => $session, 'object' => 'checkout.session', 'url' => url('/demo/checkout/'.$session), 'status' => 'complete', 'payment_status' => 'paid',
                    'payment_intent' => 'pi_'.$id, 'setup_intent' => ['id' => 'seti_'.$id, 'payment_method' => 'pm_'.$id], 'mode' => 'payment'];
            }

            // Stripe Connect onboarding: on the demo it finishes at once, so a new agency (or partner, or
            // designer) comes straight back ready to take payments (Wes demo guide, 20 Dec 2026). Before,
            // it went to Messages sent and the account stayed "pending" for good.
            if (str_contains($path, '/account_links')) {
                $back = $payload['return_url'] ?? null;

                return ['object' => 'account_link', 'url' => is_string($back) && $back !== '' ? $back : url('/demo/messages')];
            }
            if ($method === 'GET' && preg_match('#^/v1/accounts/([^/]+)$#', $path, $m) === 1) {
                return ['id' => $m[1], 'object' => 'account', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true,
                    'requirements' => ['currently_due' => [], 'past_due' => [], 'disabled_reason' => null]];
            }

            return ['id' => $id, 'object' => 'demo', 'status' => 'succeeded', 'url' => url('/demo/messages'), 'data' => [], 'has_more' => false];
        }

        return ['id' => $id, 'ok' => true, 'success' => true, 'status' => 'ok', 'data' => [], 'value' => [], 'items' => [], 'results' => [], 'MessageId' => $id];
    }

    /**
     * realestate.com.au and Domain answer like the real APIs, so a demo listing goes "live" on them and
     * its ad link shows (Wes demo guide, 20 Dec 2026). Before, the sign-in failed, the listing was
     * marked refused and the agency got "refused" emails. Nothing leaves the server either way.
     *
     * @return array<string, mixed>|null
     */
    private static function portalAnswer(string $host, string $method, string $path, string $id, string $raw): ?array
    {
        $rea = str_contains($host, 'realestate.com.au');
        if (! $rea && ! str_contains($host, 'domain.com.au')) {
            return null;
        }
        if (str_contains($path, 'token')) {
            return ['access_token' => 'demo-'.$id, 'token_type' => 'Bearer', 'expires_in' => 3600];
        }
        if ($rea) {
            if ($method === 'POST') {
                // The report must name the listing, so the upload id carries its REAXML unique id.
                $unique = preg_match('#<uniqueID>([^<]+)</uniqueID>#', $raw, $m) === 1 ? $m[1] : $id;

                return ['uploadId' => 'demo-'.rtrim(strtr(base64_encode($unique), '+/', '-_'), '=')];
            }
            $unique = (string) base64_decode(strtr(Str::after((string) Str::afterLast($path, '/'), 'demo-'), '-_', '+/'), true);

            return ['progress' => 'COMPLETE', 'listings' => [[
                'uniqueId' => $unique, 'status' => 'ACCEPTED', 'listingId' => (string) (140000000 + crc32($unique) % 9000000),
                'url' => 'https://www.realestate.com.au/property-demo-'.(140000000 + crc32($unique) % 9000000),
            ]]];
        }
        $ad = (string) (2019000000 + crc32($path) % 900000);
        if (str_contains($path, '/processingReports/')) {
            return ['status' => 'Processed', 'adId' => (string) (2019000000 + crc32((string) Str::afterLast($path, '/')) % 900000)];
        }
        if ($method === 'POST') {
            $report = 'demo-report-'.$id;

            return ['id' => $report, 'adId' => (string) (2019000000 + crc32($report) % 900000)];
        }

        return ['id' => $id, 'adId' => $ad];
    }
}
