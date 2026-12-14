<?php

namespace App\Domain\Developer;

use App\Support\Brand;
use Symfony\Component\Yaml\Yaml;

/**
 * The interactive API reference (Sprint 13.1), read from the published OpenAPI documents so
 * the reference and the contract are always the same file.
 */
class ApiReference
{
    public const VERSIONS = ['v1'];

    /**
     * @return array{title: string, description: string, server: string, operations: list<array{id: string, method: string, path: string, summary: string, description: string, scopes: list<string>, parameters: list<array{name: string, in: string, required: bool, description: string}>, responses: list<string>}>}|null
     */
    public function load(string $version): ?array
    {
        $file = resource_path("api/openapi-{$version}.yaml");
        if (! in_array($version, $this->versions(), true) || ! is_file($file)) {
            return null;
        }
        /** @var array<string, mixed> $doc */
        $doc = Yaml::parse(Brand::text((string) file_get_contents($file))); // the brand from .env (Sprint 38.3)
        $operations = [];
        foreach ((array) ($doc['paths'] ?? []) as $path => $methods) {
            foreach ((array) $methods as $method => $op) {
                if (! in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true) || ! is_array($op)) {
                    continue;
                }
                $scopes = [];
                foreach ((array) ($op['security'] ?? []) as $requirement) {
                    foreach ((array) $requirement as $list) {
                        $scopes = [...$scopes, ...array_map('strval', (array) $list)];
                    }
                }
                $operations[] = [
                    'id' => (string) ($op['operationId'] ?? $method.str_replace(['/', '{', '}'], ['-', '', ''], (string) $path)),
                    'method' => strtoupper((string) $method),
                    'path' => (string) $path,
                    'summary' => (string) ($op['summary'] ?? ''),
                    'description' => trim((string) ($op['description'] ?? '')),
                    'scopes' => array_values(array_unique($scopes)),
                    'parameters' => array_values(array_map(fn (array $p) => [
                        'name' => (string) $p['name'], 'in' => (string) ($p['in'] ?? ''), 'required' => (bool) ($p['required'] ?? false), 'description' => trim((string) ($p['description'] ?? '')),
                    ], array_filter((array) ($op['parameters'] ?? []), fn ($p) => is_array($p) && isset($p['name'])))),
                    'responses' => array_map('strval', array_keys((array) ($op['responses'] ?? []))),
                ];
            }
        }

        return [
            'title' => (string) ($doc['info']['title'] ?? Brand::name().' API'),
            'description' => trim((string) ($doc['info']['description'] ?? '')),
            'server' => (string) ($doc['servers'][0]['url'] ?? ''),
            'operations' => $operations,
        ];
    }

    /**
     * @return list<string>
     */
    public function versions(): array
    {
        return array_values(array_filter(['v1', 'v2'], fn (string $v) => is_file(resource_path("api/openapi-{$v}.yaml"))));
    }
}
