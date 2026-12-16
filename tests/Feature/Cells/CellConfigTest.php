<?php

namespace Tests\Feature\Cells;

use Tests\TestCase;

/** Sprint 49.1: the settings a production-grade cell needs are there, and off by default. */
class CellConfigTest extends TestCase
{
    /**
     * Reads the config files with these settings, as a server's .env would set them.
     *
     * @param  array<string, string>  $env
     * @return array<string, array<string, mixed>>
     */
    private function database(array $env): array
    {
        $keys = ['DB_SSLMODE', 'DB_EMULATE_PREPARES', 'DB_READ_HOST', 'DB_READ_PORT', 'DB_HOST', 'FILES_ON_SPACES'];
        $saved = [];
        foreach ($keys as $k) {
            $saved[$k] = [$_SERVER[$k] ?? null, $_ENV[$k] ?? null, getenv($k)];
            unset($_SERVER[$k], $_ENV[$k]);
            putenv($k);
        }
        foreach ($env as $k => $v) {
            $_SERVER[$k] = $_ENV[$k] = $v;
            putenv("{$k}={$v}");
        }
        try {
            $database = require config_path('database.php');
            $files = require config_path('filesystems.php');
        } finally {
            foreach ($saved as $k => [$server, $envValue, $put]) {
                unset($_SERVER[$k], $_ENV[$k]);
                putenv($k);
                if ($server !== null) {
                    $_SERVER[$k] = $server;
                }
                if ($envValue !== null) {
                    $_ENV[$k] = $envValue;
                }
                if ($put !== false) {
                    putenv("{$k}={$put}");
                }
            }
        }

        return ['pgsql' => $database['connections']['pgsql'], 'local' => $files['disks']['local'], 'public' => $files['disks']['public']];
    }

    public function test_defaults_change_nothing(): void
    {
        $c = $this->database([]);
        $this->assertSame('prefer', $c['pgsql']['sslmode']);
        $this->assertSame([], $c['pgsql']['options']);
        $this->assertArrayNotHasKey('read', $c['pgsql']);
        $this->assertSame('local', $c['local']['driver']);
        $this->assertSame('local', $c['public']['driver']);
    }

    public function test_managed_database_pool_read_copy_and_spaces_are_switched_on_by_settings(): void
    {
        $c = $this->database(['DB_SSLMODE' => 'require', 'DB_EMULATE_PREPARES' => 'true', 'DB_HOST' => 'primary.db', 'DB_READ_HOST' => 'read-1.db, read-2.db', 'FILES_ON_SPACES' => 'true']);
        $this->assertSame('require', $c['pgsql']['sslmode']);
        $this->assertSame([\PDO::ATTR_EMULATE_PREPARES => true], $c['pgsql']['options']);
        $this->assertSame(['read-1.db', 'read-2.db'], $c['pgsql']['read']['host']);
        $this->assertSame(['primary.db'], $c['pgsql']['write']['host']);
        $this->assertTrue($c['pgsql']['sticky']);
        $this->assertSame('spaces', $c['local']['driver']);
        $this->assertSame('cell-1/private', $c['local']['root']);
        $this->assertSame('public', $c['public']['visibility']);
    }

    public function test_the_cell_scripts_parse_and_hold_no_secrets(): void
    {
        $dir = dirname(__DIR__, 3).'/deploy/cell';
        foreach (['provision.sh', 'deploy-cell.sh'] as $script) {
            exec('bash -n '.escapeshellarg("{$dir}/{$script}").' 2>&1', $out, $code);
            $this->assertSame(0, $code, "{$script}: ".implode("\n", $out));
        }
        $example = (string) file_get_contents("{$dir}/env.cell.example");
        $this->assertDoesNotMatchRegularExpression('/(PASSWORD|SECRET|KEY)=(?!__)[^\s#]+/', $example);
        $this->assertStringContainsString('proxy_protocol', (string) file_get_contents("{$dir}/Caddyfile"));
        $this->assertStringContainsString('storage redis', (string) file_get_contents("{$dir}/Caddyfile"));
    }
}
