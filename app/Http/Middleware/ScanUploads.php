<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Security\Events\UploadBlocked;
use App\Domain\Shared\Security\UploadFinding;
use App\Domain\Shared\Security\UploadScanner;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks every uploaded file on every request (web, API and webhooks) before a controller runs,
 * so no upload route can be missed (Sprint 62.1). A blocked file stops the request with a plain
 * error on the form field that carried it.
 */
class ScanUploads
{
    public const MESSAGE = 'This file was blocked because it isn\'t safe to store. Please choose a different file.';

    public const UNAVAILABLE = 'Uploads are paused for a moment while the virus scanner restarts. Please try again in a few minutes.';

    public function __construct(private readonly UploadScanner $scanner, private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $errors = [];
        foreach (self::files($request->allFiles()) as $key => $file) {
            $finding = $this->scanner->check($file);
            if ($finding === null) {
                continue;
            }
            $this->record($request, $key, $file, $finding);
            $errors[$key] = $finding->kind === 'scanner_unavailable' ? self::UNAVAILABLE : self::MESSAGE;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $next($request);
    }

    /**
     * Flattens nested upload arrays to dotted keys ("photos.2" => file).
     *
     * @param  array<array-key, mixed>  $files
     * @return array<string, UploadedFile>
     */
    public static function files(array $files, string $prefix = ''): array
    {
        $flat = [];
        foreach ($files as $key => $value) {
            $name = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if ($value instanceof UploadedFile) {
                $flat[$name] = $value;
            } elseif (is_array($value)) {
                $flat += self::files($value, $name);
            }
        }

        return $flat;
    }

    private function record(Request $request, string $key, UploadedFile $file, UploadFinding $finding): void
    {
        $details = [
            'field' => $key,
            'file' => mb_substr($file->getClientOriginalName(), 0, 200),
            'size' => $file->getSize(),
            'kind' => $finding->kind,
            'detail' => $finding->detail,
            'path' => '/'.ltrim($request->path(), '/'),
        ];
        Log::warning('Upload blocked', $details);
        $this->audit->log($finding->kind === 'scanner_unavailable' ? 'security.upload_scanner_unavailable' : 'security.upload_blocked', null, [], $details);
        event(new UploadBlocked($details));
    }
}
