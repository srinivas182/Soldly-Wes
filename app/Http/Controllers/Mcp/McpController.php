<?php

namespace App\Http\Controllers\Mcp;

use App\Domain\Mcp\McpServer;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The public MCP endpoint at /mcp (Sprint 16.3) for ChatGPT apps, Claude connectors and other AI
 * assistants. Streamable HTTP: messages are POSTed and answered with JSON. There is no stream to
 * open, so GET answers 405. Browsers on other sites are refused (DNS rebinding protection).
 */
class McpController extends Controller
{
    public function __construct(private readonly McpServer $server, private readonly Settings $settings) {}

    public function post(Request $request): JsonResponse|Response
    {
        if (! $this->settings->get('mcp.enabled', true)) {
            return response()->json($this->server->error(null, -32000, Brand::name().'\'s connection for AI assistants is switched off just now.'), 503);
        }
        if (! $this->originAllowed($request->headers->get('Origin'))) {
            return response()->json($this->server->error(null, -32000, 'This origin is not allowed.'), 403);
        }
        $body = json_decode($request->getContent(), true);
        if (! is_array($body) || $body === []) {
            return response()->json($this->server->error(null, -32700, 'Parse error.'), 400);
        }
        $batch = array_is_list($body);
        /** @var list<mixed> $messages */
        $messages = $batch ? array_slice($body, 0, 20) : [$body];

        $session = $request->headers->get('Mcp-Session-Id');
        $client = $this->server->clientFor($session);
        $newSession = null;
        $replies = [];
        foreach ($messages as $message) {
            if (! is_array($message)) {
                $replies[] = $this->server->error(null, -32600, 'Invalid request.');

                continue;
            }
            /** @var array<string, mixed> $message */
            if (($message['method'] ?? null) === 'initialize') {
                $info = $message['params']['clientInfo'] ?? [];
                $client = is_array($info) && is_string($info['name'] ?? null) ? Str::limit(trim($info['name']), 60, '') : 'unknown';
                $newSession = $this->server->startSession($client);
            }
            $reply = $this->server->handle($message, $client, (string) $request->ip());
            if ($reply !== null) {
                $replies[] = $reply;
            }
        }

        $headers = $newSession !== null ? ['Mcp-Session-Id' => $newSession] : [];
        if ($replies === []) {
            return response('', 202, $headers);
        }

        return response()->json($batch ? $replies : $replies[0], 200, $headers);
    }

    public function get(): Response
    {
        return response('', 405, ['Allow' => 'POST, DELETE']);
    }

    /** The client ends its session. */
    public function delete(Request $request): Response
    {
        if (($session = $request->headers->get('Mcp-Session-Id')) !== null) {
            Cache::forget("mcp:session:{$session}");
        }

        return response('', 204);
    }

    private function originAllowed(?string $origin): bool
    {
        if ($origin === null || $origin === '' || $origin === 'null') {
            return true; // server-to-server calls (ChatGPT, Claude) send none
        }
        $host = Str::lower((string) parse_url($origin, PHP_URL_HOST));
        $own = Str::lower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        foreach ([...(array) config('mcp.allowed_origin_hosts'), $own] as $allowed) {
            $allowed = Str::lower((string) $allowed);
            if ($allowed !== '' && ($host === $allowed || Str::endsWith($host, '.'.$allowed))) {
                return true;
            }
        }

        return false;
    }
}
