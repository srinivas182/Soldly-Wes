<?php

namespace App\Domain\Mcp;

use App\Domain\Mcp\Models\McpRequest;
use App\Support\Brand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * SoldSolo's Model Context Protocol server (Sprint 16.3), so ChatGPT apps, Claude connectors and
 * other AI assistants can search and open SoldSolo homes. JSON-RPC 2.0 over Streamable HTTP, answered
 * as plain JSON (no server-sent events: every tool answers at once).
 *
 * Usage is counted per tool and client for the admin page. What buyers ask is never kept.
 */
class McpServer
{
    public const PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    /** Enquiries one caller can send in an hour. */
    public const ENQUIRIES_PER_HOUR = 5;

    public function __construct(private readonly HomeTools $tools) {}

    /** Start a session; the client's name is kept with it so usage and enquiries can be credited. */
    public function startSession(string $client): string
    {
        $id = Str::uuid()->toString();
        Cache::put("mcp:session:{$id}", Str::limit($client, 60, ''), now()->addDay());

        return $id;
    }

    public function clientFor(?string $session): string
    {
        $name = $session !== null && $session !== '' ? Cache::get("mcp:session:{$session}") : null;

        return is_string($name) && $name !== '' ? $name : 'unknown';
    }

    /**
     * Answer one JSON-RPC message. Notifications (no id) get null: nothing to send back.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|null
     */
    public function handle(array $message, string $client, string $ip): ?array
    {
        $id = $message['id'] ?? null;
        $method = $message['method'] ?? null;
        if (($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($method)) {
            return $this->error($id, -32600, 'Invalid request.');
        }
        if (! array_key_exists('id', $message)) {
            return null; // notifications/initialized and friends
        }
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($method) {
            'initialize' => $this->result($id, [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::PROTOCOL_VERSIONS, true) ? $params['protocolVersion'] : self::PROTOCOL_VERSIONS[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'soldly', 'title' => Brand::name().' homes', 'version' => '1.0.0'],
                'instructions' => 'Search live Australian homes for sale or rent on '.Brand::name().', including private sales by owners. Share the listing link with each home. '
                    .'Never send an enquiry until the buyer has seen the exact message and said yes.',
            ]),
            'ping' => $this->result($id, []),
            'tools/list' => $this->result($id, ['tools' => $this->tools->definitions()]),
            'tools/call' => $this->call($id, $params, $client, $ip),
            default => $this->error($id, -32601, "Method not found: {$method}"),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function call(mixed $id, array $params, string $client, string $ip): array
    {
        $name = (string) ($params['name'] ?? '');
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        if (! in_array($name, ['search_homes', 'get_home', 'inspection_times', 'send_enquiry'], true)) {
            return $this->error($id, -32602, "Unknown tool: {$name}");
        }

        try {
            if ($name === 'send_enquiry' && ($args['confirm_token'] ?? '') !== '') {
                $key = 'mcp-enquiry:'.$ip;
                if (RateLimiter::tooManyAttempts($key, self::ENQUIRIES_PER_HOUR)) {
                    throw new ToolError('Too many enquiries have been sent from here in the last hour. Please try again later, or use the listing page.');
                }
                RateLimiter::hit($key, 3600);
            }
            $out = match ($name) {
                'search_homes' => $this->tools->searchHomes($args, $client),
                'get_home' => $this->tools->getHome($args, $client),
                'inspection_times' => $this->tools->inspectionTimes($args, $client),
                default => $this->tools->sendEnquiry($args, $client, $ip),
            };
            $this->count($name, $client, $out['count'], true, $name === 'send_enquiry' && ($out['data']['sent'] ?? false) === true);

            return $this->result($id, ['content' => [['type' => 'text', 'text' => $out['text']]], 'structuredContent' => $out['data'], 'isError' => false]);
        } catch (ToolError $e) {
            $this->count($name, $client, 0, false, false);

            return $this->result($id, ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true]);
        } catch (Throwable $e) {
            report($e);
            $this->count($name, $client, 0, false, false);

            return $this->result($id, ['content' => [['type' => 'text', 'text' => Brand::name().' couldn\'t answer just now. Please try again shortly.']], 'isError' => true]);
        }
    }

    private function count(string $tool, string $client, int $results, bool $ok, bool $sent): void
    {
        McpRequest::query()->create(['tool' => $tool, 'client' => Str::limit($client, 60, ''), 'results' => $results, 'ok' => $ok, 'enquiry_sent' => $sent]);
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function result(mixed $id, array $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result === [] ? new \stdClass : $result];
    }

    /** @return array<string, mixed> */
    public function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
