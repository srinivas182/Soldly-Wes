<?php

namespace App\Console\Commands;

use App\Domain\Listing\Models\Listing;
use App\Domain\Sale\Models\Sale;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Sprint 8 decision 10: documents on a listing that never sold are deleted two years after it
 * closed. Sale records (with their documents) are kept seven years after settlement, then deleted.
 * Hashes and the sharing log stay, so records still prove what was given.
 */
class VaultRetention extends Command
{
    protected $signature = 'soldly:vault:retention';

    protected $description = 'Delete vault files past their retention period';

    public function handle(AuditLogger $audit): int
    {
        $count = 0;
        $closed = Listing::acrossAgencies()->withTrashed()->whereIn('status', ['withdrawn', 'archived', 'off_market'])
            ->where('updated_at', '<', now()->subYears(2))
            ->whereNotIn('id', Sale::query()->whereIn('status', ['open', 'unconditional', 'settled'])->select('listing_id'))->pluck('id');
        $settled = Sale::query()->where('status', 'settled')->where('settled_at', '<', now()->subYears(7))->pluck('listing_id');

        foreach ($closed->merge($settled)->unique() as $listingId) {
            DocumentVersion::query()->whereNull('file_deleted_at')
                ->whereIn('document_id', Document::query()->withTrashed()->where('listing_id', $listingId)->select('id'))
                ->each(function (DocumentVersion $v) use (&$count): void {
                    Storage::disk($v->disk)->delete($v->path);
                    $v->forceFill(['file_deleted_at' => now()])->save();
                    $count++;
                });
            Document::query()->where('listing_id', $listingId)->delete();
        }
        $audit->log('vault.retention', null, [], ['files' => $count]);
        $this->info("{$count} files deleted.");

        return self::SUCCESS;
    }
}
