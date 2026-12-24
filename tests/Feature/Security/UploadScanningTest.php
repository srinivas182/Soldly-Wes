<?php

namespace Tests\Feature\Security;

use App\Domain\Shared\Audit\AuditLog;
use App\Domain\Shared\Security\ClamAvScanner;
use App\Domain\Shared\Security\NoVirusScanner;
use App\Domain\Shared\Security\UploadScanner;
use App\Domain\Shared\Security\VirusScanner;
use App\Domain\Shared\Security\VirusVerdict;
use App\Http\Middleware\ScanUploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Sprint 62.1: every upload is checked, and scanned for viruses when ClamAV is on. */
class UploadScanningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->post('/_test/upload', fn () => response('stored'));
        Route::middleware('api')->post('/api/_test/upload', fn () => response()->json(['ok' => true]));
    }

    private function file(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }

    private function scanner(?VirusScanner $virus = null, bool $failOpen = false): UploadScanner
    {
        return new UploadScanner($virus ?? new NoVirusScanner, $failOpen);
    }

    public function test_ordinary_files_pass(): void
    {
        $scanner = $this->scanner();

        $this->assertNull($scanner->check($this->file('house.png', $this->png())));
        $this->assertNull($scanner->check(UploadedFile::fake()->image('front.jpg')));
        $this->assertNull($scanner->check($this->file('contract.pdf', "%PDF-1.7\n1 0 obj\n<<>>\nendobj\ntrailer\n%%EOF")));
        $this->assertNull($scanner->check($this->file('contacts.csv', "name,email\nJess,jess@example.test\n")));
        $this->assertNull($scanner->check($this->file('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10" fill="#123"/></svg>')));
        $this->assertNull($scanner->check(UploadedFile::fake()->create('placeholder.pdf', 10))); // zeros, as in other tests
    }

    public function test_programs_scripts_and_hidden_code_are_blocked(): void
    {
        $scanner = $this->scanner();

        $this->assertSame('program', $scanner->check($this->file('invoice.pdf', "MZ\x90\x00rest of a program"))?->kind);
        $this->assertSame('program', $scanner->check($this->file('tool', "\x7fELF\x02\x01\x01"))?->kind);
        $this->assertSame('program', $scanner->check($this->file('notes.txt', "#!/bin/sh\nrm -rf /"))?->kind);
        $this->assertSame('php', $scanner->check($this->file('report.csv', "a,b\n<?PHP system(\$_GET['c']); ?>"))?->kind);
        $this->assertSame('php', $scanner->check($this->file('photo.png', $this->png().'<?php echo 1;'))?->kind);
        $this->assertSame('mismatch', $scanner->check($this->file('photo.jpg', '<html><body>hi</body></html>'))?->kind);
        $this->assertSame('script', $scanner->check($this->file('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'))?->kind);
        $this->assertSame('script', $scanner->check($this->file('page.html', '<p>Hi</p><script>steal()</script>'))?->kind);
        $this->assertSame('script', $scanner->check($this->file('logo.svg', '<svg><a href="javascript:alert(1)">x</a></svg>'))?->kind);
    }

    public function test_risky_names_are_blocked_even_with_a_safe_last_extension(): void
    {
        $scanner = $this->scanner();

        $this->assertSame('risky_name', $scanner->check($this->file('photo.php.jpg', $this->png()))?->kind);
        $this->assertSame('risky_name', $scanner->check($this->file('setup.exe', 'hello'))?->kind);
        $this->assertSame('risky_name', $scanner->check($this->file('.htaccess', 'Options +ExecCGI'))?->kind);
        $this->assertNull($scanner->checkName('Smith St.photos.final.png'));
    }

    public function test_viruses_found_by_clamav_are_blocked_and_an_unreachable_scanner_fails_closed(): void
    {
        $infected = new class implements VirusScanner
        {
            public function enabled(): bool
            {
                return true;
            }

            public function scan(string $path): VirusVerdict
            {
                return VirusVerdict::infected('Eicar-Test-Signature');
            }
        };
        $down = new class implements VirusScanner
        {
            public function enabled(): bool
            {
                return true;
            }

            public function scan(string $path): VirusVerdict
            {
                return VirusVerdict::unavailable('could not connect');
            }
        };

        $finding = $this->scanner($infected)->check($this->file('house.png', $this->png()));
        $this->assertSame('virus', $finding?->kind);
        $this->assertStringContainsString('Eicar-Test-Signature', (string) $finding?->detail);

        $this->assertSame('scanner_unavailable', $this->scanner($down)->check($this->file('house.png', $this->png()))?->kind);
        $this->assertNull($this->scanner($down, failOpen: true)->check($this->file('house.png', $this->png())));
        // Bigger than clamd accepts: the built-in checks only.
        $this->assertNull((new UploadScanner($infected, false, 10))->check($this->file('house.png', $this->png())));
    }

    public function test_clamd_replies_are_read_correctly(): void
    {
        $this->assertTrue(ClamAvScanner::parse("stream: OK\0")->isClean());
        $found = ClamAvScanner::parse("stream: Win.Test.EICAR_HDB-1 FOUND\0");
        $this->assertTrue($found->isInfected());
        $this->assertSame('Win.Test.EICAR_HDB-1', $found->detail);
        $this->assertSame('unavailable', ClamAvScanner::parse('INSTREAM size limit exceeded. ERROR')->status);
        $this->assertSame('unavailable', ClamAvScanner::parse('')->status);
        // Nothing listening: a clear "could not be reached".
        $this->assertSame('unavailable', (new ClamAvScanner('127.0.0.1:1', 1))->scan(__FILE__)->status);
    }

    public function test_the_scanner_is_chosen_from_the_settings(): void
    {
        $this->assertFalse(app(VirusScanner::class)->enabled());

        config(['compliance.vault.clamd' => 'clamav:3310']);
        $this->app->forgetInstance(VirusScanner::class);
        $this->assertInstanceOf(ClamAvScanner::class, app(VirusScanner::class));
    }

    public function test_every_web_form_refuses_an_unsafe_file_with_a_plain_error_and_an_audit_entry(): void
    {
        $this->from('/_test/form')
            ->post('/_test/upload', ['photos' => [$this->file('ok.png', $this->png()), $this->file('bad.php.png', $this->png())]])
            ->assertRedirect('/_test/form')
            ->assertSessionHasErrors(['photos.1' => ScanUploads::MESSAGE]);

        $log = AuditLog::query()->where('event', 'security.upload_blocked')->sole();
        $this->assertSame('bad.php.png', $log->new_values['file'] ?? null);
        $this->assertSame('photos.1', $log->new_values['field'] ?? null);

        $this->post('/_test/upload', ['photo' => $this->file('ok.png', $this->png())])->assertOk()->assertSee('stored');
    }

    public function test_the_api_refuses_an_unsafe_file_with_json(): void
    {
        $this->postJson('/api/_test/upload', ['file' => $this->file('run.sh', "#!/bin/sh\necho hi")])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }
}
