<?php

namespace Tests\Feature\Cells;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 49.1: the app's disks on DigitalOcean Spaces, against a stand-in Spaces server. */
class SpacesDiskTest extends TestCase
{
    /** @var array<string, array{body: string, acl: string, type: string}> */
    private array $objects = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.disks.cellfiles' => [
            'driver' => 'spaces', 'key' => 'DO00KEY', 'secret' => 'secret', 'region' => 'syd1', 'bucket' => 'soldly-files',
            'endpoint' => '', 'root' => 'cell-1/private', 'visibility' => 'private',
        ], 'filesystems.disks.cellpublic' => [
            'driver' => 'spaces', 'key' => 'DO00KEY', 'secret' => 'secret', 'region' => 'syd1', 'bucket' => 'soldly-files',
            'endpoint' => '', 'root' => 'cell-1/public', 'visibility' => 'public', 'url' => 'https://soldly-files.syd1.cdn.digitaloceanspaces.com/cell-1/public',
        ]]);
        Http::fake(['soldly-files.syd1.digitaloceanspaces.com/*' => fn (HttpRequest $r) => $this->spaces($r)]);
    }

    private function spaces(HttpRequest $r): mixed
    {
        $this->assertStringStartsWith('AWS4-HMAC-SHA256 Credential=DO00KEY/', $r->header('authorization')[0] ?? '');
        $url = parse_url($r->url());
        $key = rawurldecode(ltrim((string) ($url['path'] ?? ''), '/'));
        parse_str((string) ($url['query'] ?? ''), $query);
        if ($key === '' && ($query['list-type'] ?? null) === '2') {
            $prefix = (string) ($query['prefix'] ?? '');
            $items = array_filter(array_keys($this->objects), fn (string $k) => str_starts_with($k, $prefix));
            $xml = '<ListBucketResult><IsTruncated>false</IsTruncated>';
            foreach ($items as $k) {
                $xml .= '<Contents><Key>'.htmlspecialchars($k).'</Key><Size>'.strlen($this->objects[$k]['body']).'</Size><LastModified>2026-12-16T00:00:00.000Z</LastModified></Contents>';
            }

            return Http::response($xml.'</ListBucketResult>');
        }

        return match ($r->method()) {
            'PUT' => array_key_exists('acl', $query)
                ? (($this->objects[$key]['acl'] = $r->header('x-amz-acl')[0]) ? Http::response('') : Http::response(''))
                : (isset($r->header('x-amz-copy-source')[0])
                    ? (($this->objects[$key] = $this->objects[rawurldecode(substr(explode('/', ltrim($r->header('x-amz-copy-source')[0], '/'), 2)[1], 0))] ?? null) ? Http::response('') : Http::response('', 404))
                    : (($this->objects[$key] = ['body' => $r->body(), 'acl' => $r->header('x-amz-acl')[0] ?? 'private', 'type' => $r->header('content-type')[0] ?? '']) ? Http::response('') : Http::response(''))),
            'GET' => isset($this->objects[$key]) ? Http::response($this->objects[$key]['body']) : Http::response('', 404),
            'HEAD' => isset($this->objects[$key]) ? Http::response('', 200, ['Content-Length' => (string) strlen($this->objects[$key]['body']), 'Content-Type' => $this->objects[$key]['type']]) : Http::response('', 404),
            'DELETE' => (function () use ($key) {
                unset($this->objects[$key]);

                return Http::response('', 204);
            })(),
            default => Http::response('', 405),
        };
    }

    public function test_private_files_are_written_read_listed_copied_and_deleted_under_the_cells_folder(): void
    {
        $disk = Storage::disk('cellfiles');
        $this->assertTrue($disk->put('ideas/shot one.png', 'PNGDATA'));
        $this->assertSame(['body' => 'PNGDATA', 'acl' => 'private'], array_intersect_key($this->objects['cell-1/private/ideas/shot one.png'], ['body' => 1, 'acl' => 1]));
        $this->assertTrue($disk->exists('ideas/shot one.png'));
        $this->assertFalse($disk->exists('ideas/missing.png'));
        $this->assertSame('PNGDATA', $disk->get('ideas/shot one.png'));
        $this->assertSame(7, $disk->size('ideas/shot one.png'));
        $this->assertSame(['ideas/shot one.png'], $disk->allFiles('ideas'));
        $this->assertTrue($disk->copy('ideas/shot one.png', 'ideas/copy.png'));
        $this->assertSame('PNGDATA', $disk->get('ideas/copy.png'));
        $this->assertTrue($disk->delete('ideas/shot one.png'));
        $this->assertFalse($disk->exists('ideas/shot one.png'));
        $this->assertStringContainsString('X-Amz-Signature=', $disk->temporaryUrl('ideas/copy.png', now()->addMinutes(5)));
        $this->assertSame('PNGDATA', $disk->response('ideas/copy.png')->getContent() ?: $this->streamed($disk->response('ideas/copy.png')));
    }

    public function test_public_files_are_public_and_served_from_the_cdn(): void
    {
        $disk = Storage::disk('cellpublic');
        $disk->put('logos/agency 7.png', 'LOGO');
        $this->assertSame('public-read', $this->objects['cell-1/public/logos/agency 7.png']['acl']);
        $this->assertSame('https://soldly-files.syd1.cdn.digitaloceanspaces.com/cell-1/public/logos/agency%207.png', $disk->url('logos/agency 7.png'));
    }

    public function test_files_stay_on_the_server_unless_switched_on(): void
    {
        $this->assertSame('local', config('filesystems.disks.local.driver'));
        $this->assertSame('local', config('filesystems.disks.public.driver'));
    }

    private function streamed(mixed $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }
}
