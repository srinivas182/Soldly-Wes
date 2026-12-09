<?php

namespace App\Domain\Vault\Jobs;

use App\Domain\Ai\AiClient;
use App\Domain\Vault\Models\DocumentVersion;
use App\Domain\Vault\Vault;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Reads the issue date of an uploaded certificate or report (Amazon Bedrock, Sydney), so stale
 * documents can be flagged. The seller sees "read by AI: check it" and can correct it. Nothing
 * legal is written by AI.
 */
class ReadDocumentDate implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    private const SYSTEM = <<<'TXT'
You read one Australian property document: a certificate, search, report, statement or contract.
Reply with JSON only: {"issued_on": "YYYY-MM-DD"|null}, the date the document was issued, inspected or prepared, exactly as written.
Never guess a date that is not written. If there are several, use the issue or inspection date.
TXT;

    public function __construct(public readonly int $versionId) {}

    public function handle(AiClient $ai, Vault $vault): void
    {
        $version = DocumentVersion::query()->with('document')->find($this->versionId);
        if ($version === null || $version->issued_on !== null || $version->file_deleted_at !== null || ! $ai->available()) {
            return;
        }
        $bytes = $vault->read($version);
        $block = $version->mime === 'application/pdf'
            ? ['type' => 'document', 'media_type' => 'application/pdf', 'data' => base64_encode($bytes)]
            : ['type' => 'image', 'media_type' => $version->mime, 'data' => base64_encode($bytes)];
        try {
            $data = $ai->complete((string) config('verification.models.finance_reader'), self::SYSTEM, [$block, ['type' => 'text', 'text' => 'Read the issue date.']], 100)->json();
        } catch (Throwable $e) {
            report($e);

            return;
        }
        $date = $data['issued_on'] ?? null;
        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && Carbon::parse($date)->lte(now())) {
            $version->forceFill(['issued_on' => $date, 'issued_on_source' => 'ai'])->save();
        }
    }
}
