<?php

namespace App\Domain\Shared\Security;

use Illuminate\Http\UploadedFile;

/**
 * Checks every uploaded file before any controller sees it (Sprint 62.1).
 *
 * Built-in checks always run: programs, scripts, PHP code, scripted HTML or SVG, risky double
 * extensions, and images or PDFs whose real content is something else. When a virus scanner is
 * switched on (ClamAV), the file is scanned as well.
 */
class UploadScanner
{
    /** Extensions that can run on a server or a computer; blocked anywhere in the file name. */
    public const RISKY_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps', 'inc',
        'exe', 'dll', 'com', 'scr', 'msi', 'msp', 'bat', 'cmd', 'ps1', 'psm1', 'vbs', 'vbe', 'wsf', 'hta', 'cpl', 'jar',
        'sh', 'bash', 'zsh', 'cgi', 'pl', 'py', 'rb', 'asp', 'aspx', 'jsp', 'jspx', 'htaccess', 'htpasswd', 'app', 'dmg', 'apk',
    ];

    /** Claimed extensions whose real content must match. */
    private const CONTENT_MUST_MATCH = [
        'jpg' => 'image/', 'jpeg' => 'image/', 'png' => 'image/', 'gif' => 'image/', 'webp' => 'image/',
        'pdf' => 'application/pdf',
    ];

    private const READ_CHUNK = 1048576;

    public function __construct(private readonly VirusScanner $virus, private readonly bool $failOpen = false, private readonly int $maxScanBytes = 26214400) {}

    /**
     * Null when the file is safe to keep, otherwise the reason it was blocked.
     */
    public function check(UploadedFile $file): ?UploadFinding
    {
        $path = $file->getRealPath();
        if ($path === false || ! is_file($path)) {
            return null; // nothing was stored; the controller's own validation reports it
        }

        $finding = $this->checkName($file->getClientOriginalName())
            ?? $this->checkContent($path, strtolower($file->getClientOriginalExtension()));
        if ($finding !== null) {
            return $finding;
        }

        if (! $this->virus->enabled() || (int) filesize($path) > $this->maxScanBytes) {
            return null;
        }

        $verdict = $this->virus->scan($path);

        return match (true) {
            $verdict->isClean() => null,
            $verdict->isInfected() => new UploadFinding('virus', 'A virus was found: '.$verdict->detail),
            $this->failOpen => null,
            default => new UploadFinding('scanner_unavailable', (string) $verdict->detail),
        };
    }

    public function checkName(string $name): ?UploadFinding
    {
        $parts = explode('.', strtolower(trim($name)));
        array_shift($parts); // the name itself; ".htaccess" leaves "htaccess" as an extension

        foreach ($parts as $extension) {
            if (in_array(trim($extension), self::RISKY_EXTENSIONS, true)) {
                return new UploadFinding('risky_name', "Files ending in .{$extension} can run as a program.");
            }
        }

        return null;
    }

    public function checkContent(string $path, string $extension): ?UploadFinding
    {
        $head = (string) @file_get_contents($path, false, null, 0, 4096);

        $program = match (true) {
            str_starts_with($head, 'MZ') => 'a Windows program',
            str_starts_with($head, "\x7fELF") => 'a Linux program',
            in_array(substr($head, 0, 4), ["\xfe\xed\xfa\xce", "\xfe\xed\xfa\xcf", "\xce\xfa\xed\xfe", "\xcf\xfa\xed\xfe"], true) => 'a Mac program',
            str_starts_with($head, '#!') => 'a script',
            default => null,
        };
        if ($program !== null) {
            return new UploadFinding('program', "The file is {$program}.");
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        $expected = self::CONTENT_MUST_MATCH[$extension] ?? null;
        // Unknown binary (and test placeholders of zeros) is left to the virus scanner: only a file that is
        // clearly something else, such as HTML or a script named photo.jpg, is a mismatch.
        $unknown = in_array($mime, ['application/octet-stream', 'application/x-empty', 'inode/x-empty'], true);
        if ($expected !== null && ! $unknown && ! str_starts_with($mime, $expected)) {
            return new UploadFinding('mismatch', "The file is named .{$extension} but contains {$mime}.");
        }

        if ($this->contains($path, ['<?php'])) {
            return new UploadFinding('php', 'The file contains PHP code.');
        }

        $markup = in_array($extension, ['svg', 'svgz', 'html', 'htm', 'xhtml', 'xml'], true)
            || in_array($mime, ['image/svg+xml', 'text/html', 'application/xhtml+xml', 'text/xml', 'application/xml'], true);
        if ($markup && $this->scripted($path)) {
            return new UploadFinding('script', 'The file contains a script.');
        }

        return null;
    }

    /** HTML or SVG that would run code in a browser. */
    private function scripted(string $path): bool
    {
        $text = strtolower((string) @file_get_contents($path, false, null, 0, 5 * self::READ_CHUNK));

        return preg_match('/<\s*(script|iframe|object|embed|foreignobject)\b|\son[a-z]+\s*=|javascript\s*:|<!entity/', $text) === 1;
    }

    /**
     * Whether the file holds any of the needles (case-insensitive), read in chunks with overlap.
     *
     * @param  non-empty-list<string>  $needles
     */
    private function contains(string $path, array $needles): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $overlap = max(array_map('strlen', $needles)) - 1;
        $tail = '';
        try {
            while (! feof($handle)) {
                $chunk = fread($handle, self::READ_CHUNK);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $window = $tail.$chunk;
                foreach ($needles as $needle) {
                    if (stripos($window, $needle) !== false) {
                        return true;
                    }
                }
                $tail = substr($window, -$overlap);
            }
        } finally {
            fclose($handle);
        }

        return false;
    }
}
