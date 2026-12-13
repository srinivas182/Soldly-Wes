<?php

namespace App\Domain\Developer;

use App\Domain\Api\ApiListings;
use App\Domain\Api\Webhooks\Webhooks;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Http\SafeUrl;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The webhook tester (Sprint 13.1): send any event to any address and see the request, the
 * signature, the answer and the time taken. Each app also has a temporary inbox address that
 * shows deliveries live, for developers without a server yet.
 */
class WebhookTester
{
    public const INBOX_KEEP = 50;

    public function __construct(private readonly SafeUrl $safeUrl, private readonly Sandbox $sandbox, private readonly ApiListings $listings) {}

    public static function inboxUrl(DeveloperApp $app): string
    {
        return rtrim(self::portalUrl(), '/').'/inbox/'.$app->inbox_token;
    }

    public static function portalUrl(string $path = ''): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.config('soldly.domains.developers').$path;
    }

    /** The app whose inbox this address is, if it is one. */
    public static function inboxFor(string $url): ?DeveloperApp
    {
        $prefix = rtrim(self::portalUrl(), '/').'/inbox/';
        if (! str_starts_with($url, $prefix)) {
            return null;
        }

        return DeveloperApp::query()->where('inbox_token', substr($url, strlen($prefix)))->first();
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function receive(DeveloperApp $app, string $method, array $headers, string $body): void
    {
        $keep = ['content-type', 'user-agent', 'soldly-signature', 'soldly-event-id', 'soldly-event-type'];
        DB::table('developer_inbox_requests')->insert([
            'developer_app_id' => $app->id, 'method' => $method,
            'headers' => json_encode(array_intersect_key(array_change_key_case($headers), array_flip($keep))),
            'body' => mb_substr($body, 0, 65000), 'created_at' => now(),
        ]);
        $old = DB::table('developer_inbox_requests')->where('developer_app_id', $app->id)->orderByDesc('id')->skip(self::INBOX_KEEP)->take(1000)->pluck('id');
        DB::table('developer_inbox_requests')->whereIn('id', $old)->orWhere('created_at', '<', now()->subDay())->delete();
    }

    /**
     * @return list<array{id: int, method: string, headers: array<string, string>, body: string, at: string}>
     */
    public function inbox(DeveloperApp $app): array
    {
        $out = [];
        foreach (DB::table('developer_inbox_requests')->where('developer_app_id', $app->id)->where('created_at', '>=', now()->subDay())->orderByDesc('id')->limit(self::INBOX_KEEP)->get() as $r) {
            $headers = [];
            foreach ((array) json_decode((string) $r->headers, true) as $k => $v) {
                $headers[(string) $k] = is_scalar($v) ? (string) $v : '';
            }
            $out[] = ['id' => (int) $r->id, 'method' => (string) $r->method, 'headers' => $headers, 'body' => (string) $r->body, 'at' => (string) $r->created_at];
        }

        return $out;
    }

    /**
     * Send one test event, signed with the app's webhook secret.
     *
     * @return array{url: string, headers: array<string, string>, body: string, status: int|null, response: string|null, ms: int, error: string|null}
     */
    public function send(DeveloperApp $app, string $url, string $type): array
    {
        $id = (string) Str::uuid();
        $body = (string) json_encode(['id' => $id, 'type' => $type, 'created_at' => now()->toIso8601String(), 'test' => true, 'data' => $this->data($app, $type)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $headers = [
            'Content-Type' => 'application/json',
            'Soldly-Signature' => Webhooks::signature($app->webhook_secret, now()->getTimestamp(), $body),
            'Soldly-Event-Id' => $id,
            'Soldly-Event-Type' => $type,
            'User-Agent' => 'Soldly-Webhooks/1',
        ];
        $started = microtime(true);
        $result = ['url' => $url, 'headers' => $headers, 'body' => $body, 'status' => null, 'response' => null, 'ms' => 0, 'error' => null];

        if (($inbox = self::inboxFor($url)) !== null && $inbox->is($app)) {
            $this->receive($app, 'POST', $headers, $body);

            return [...$result, 'status' => 200, 'response' => 'Saved in your test inbox.', 'ms' => (int) round((microtime(true) - $started) * 1000)];
        }
        $options = $this->safeUrl->options($url);
        if ($options === null) {
            return [...$result, 'error' => (string) $this->safeUrl->problem($url)];
        }
        try {
            $response = Http::withOptions($options)->timeout(10)->connectTimeout(5)->withHeaders($headers)->withBody($body, 'application/json')->post($url);
            $result['status'] = $response->status();
            $result['response'] = mb_substr($response->body(), 0, 2000);
            $result['error'] = $response->successful() ? null : 'Your server answered '.$response->status().'. '.Brand::name().' treats anything other than 2xx as a failure and tries again.';
        } catch (Throwable $e) {
            $result['error'] = Brand::name().' couldn’t reach that address: '.mb_substr($e->getMessage(), 0, 200);
        }
        $result['ms'] = (int) round((microtime(true) - $started) * 1000);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function data(DeveloperApp $app, string $type): array
    {
        $grant = $this->sandbox->ensure($app);
        $listing = Listing::acrossAgencies()->where('agency_id', $grant->agency_id)->where('status', 'active')->orderBy('id')->first();
        if ($listing === null) {
            return [];
        }
        $presented = $this->listings->present($listing, $grant->scopes);

        return str_starts_with($type, 'listing.') ? ['listing' => $presented] : ['listing' => ['id' => $presented['id']], 'note' => 'Sample data for '.$type.'.'];
    }
}
