<?php

namespace Tests\Feature\Operations;

use PHPUnit\Framework\TestCase;

/**
 * Runs deploy/docker/backup.sh against stand-in `docker` and `df` commands, so what it writes to
 * backups/last-backup.json (read by /health) is checked without a server.
 */
class BackupScriptTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/backup-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/bin', 0777, true);
        copy(dirname(__DIR__, 3).'/deploy/docker/backup.sh', $this->dir.'/backup.sh');
        chmod($this->dir.'/backup.sh', 0755);
        file_put_contents($this->dir.'/.env', "APP_NAME=Test\n");
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function backup(int $tarExit, int $diskUsed = 40): array
    {
        $this->stub('docker', <<<SH
            #!/usr/bin/env bash
            case "\$*" in
              *pg_dump*) head -c 20000 /dev/zero ;;
              *tar*) echo files; exit {$tarExit} ;;
            esac
            SH);
        $this->stub('df', <<<SH
            #!/usr/bin/env bash
            echo "Filesystem 1024-blocks Used Available Capacity Mounted"
            echo "/dev/vda1 100 {$diskUsed} 60 {$diskUsed}% /"
            SH);
        exec('cd '.escapeshellarg($this->dir).' && PATH='.escapeshellarg($this->dir.'/bin').':$PATH ./backup.sh 2>&1', $out);

        return (array) json_decode((string) file_get_contents($this->dir.'/backups/last-backup.json'), true);
    }

    private function stub(string $name, string $body): void
    {
        file_put_contents($this->dir.'/bin/'.$name, $body."\n");
        chmod($this->dir.'/bin/'.$name, 0755);
    }

    public function test_a_file_changing_during_the_copy_still_counts_as_a_good_backup(): void
    {
        $status = $this->backup(tarExit: 1);
        $this->assertTrue($status['ok']);
        $this->assertStringStartsWith('saved on the droplet only', $status['message']);
    }

    public function test_a_real_copy_failure_says_which_step(): void
    {
        $status = $this->backup(tarExit: 2);
        $this->assertFalse($status['ok']);
        $this->assertSame('uploaded files copy failed (tar exit 2)', $status['message']);
    }

    public function test_a_nearly_full_disk_skips_the_backup(): void
    {
        $status = $this->backup(tarExit: 0, diskUsed: 93);
        $this->assertFalse($status['ok']);
        $this->assertSame('disk 93 percent full, backup skipped', $status['message']);
        $this->assertSame([], glob($this->dir.'/backups/nightly/*') ?: []);
    }
}
