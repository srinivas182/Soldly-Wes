<?php

namespace Tests\Feature\Cells;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sprint 49.1: the tools for moving cell 1 to managed servers: files to Spaces, and a database check. */
class MoveToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploaded_files_are_copied_to_the_cells_folder_once(): void
    {
        $storage = sys_get_temp_dir().'/cell-move-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists("{$storage}/app/private/ideas");
        File::ensureDirectoryExists("{$storage}/app/public/logos");
        File::put("{$storage}/app/private/ideas/a.png", 'AAAA');
        File::put("{$storage}/app/public/logos/b.png", 'BBB');
        $this->app->useStoragePath($storage);
        config(['filesystems.cell' => ['key' => 'DO00KEY', 'secret' => 's', 'region' => 'syd1', 'bucket' => 'soldly-files', 'endpoint' => '', 'prefix' => 'cell-1']]);

        $objects = [];
        Http::fake(['soldly-files.syd1.digitaloceanspaces.com/*' => function (HttpRequest $r) use (&$objects) {
            $key = rawurldecode(ltrim((string) parse_url($r->url(), PHP_URL_PATH), '/'));
            if ($r->method() === 'PUT') {
                $objects[$key] = ['size' => strlen($r->body()), 'acl' => $r->header('x-amz-acl')[0] ?? ''];

                return Http::response('');
            }

            return isset($objects[$key]) ? Http::response('', 200, ['Content-Length' => (string) $objects[$key]['size']]) : Http::response('', 404);
        }]);

        $this->artisan('soldly:files:to-spaces --dry-run')->expectsOutputToContain('Would copy 2 file(s)')->assertSuccessful();
        $this->assertSame([], $objects);
        $this->artisan('soldly:files:to-spaces')->expectsOutputToContain('Copied 2 file(s); 0 already there; 0 failed.')->assertSuccessful();
        $this->assertSame('private', $objects['cell-1/private/ideas/a.png']['acl']);
        $this->assertSame('public-read', $objects['cell-1/public/logos/b.png']['acl']);
        $this->artisan('soldly:files:to-spaces')->expectsOutputToContain('Copied 0 file(s); 2 already there')->assertSuccessful();
        File::deleteDirectory($storage);
    }

    public function test_the_copy_needs_the_spaces_settings(): void
    {
        config(['filesystems.cell' => ['key' => null, 'secret' => null, 'bucket' => null]]);
        $this->artisan('soldly:files:to-spaces')->expectsOutputToContain('Set SPACES_KEY, SPACES_SECRET, SPACES_FILES_BUCKET first')->assertFailed();
    }

    public function test_the_database_check_passes_when_every_table_matches_and_stops_the_move_when_not(): void
    {
        $default = (array) config('database.connections.'.config('database.default'));
        config(['database.connections.old' => [...$default, 'database' => $default['database']]]);

        $this->artisan('soldly:db:compare')->expectsOutputToContain('tables match')->assertSuccessful();

        User::factory()->create(); // not yet committed: the "old" database can't see it
        $this->artisan('soldly:db:compare')->expectsOutputToContain('do not switch over')->assertFailed();
    }
}
