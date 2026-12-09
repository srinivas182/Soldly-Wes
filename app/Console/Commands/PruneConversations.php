<?php

namespace App\Console\Commands;

use App\Domain\Inbox\Models\Conversation;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Verification\FinanceProofs;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Daily: delete message bodies once the retention period has passed (2 years after the listing was
 * sold or withdrawn; for conversations without a listing, 2 years after the last message). The
 * messages stay as empty rows so counts for reports still add up. Buyers' finance letters are
 * deleted after 90 days.
 */
class PruneConversations extends Command
{
    public const DELETED = '[Deleted after the retention period]';

    protected $signature = 'soldly:inbox:retention';

    protected $description = 'Delete message bodies after the retention period';

    public function handle(): int
    {
        $cutoff = now()->subYears(max(1, (int) config('inbox.retention_years', 2)));
        $ended = [ListingStatus::Sold->value, ListingStatus::Leased->value, ListingStatus::Withdrawn->value, ListingStatus::OffMarket->value, ListingStatus::Archived->value];
        $count = 0;

        Conversation::query()->whereNull('bodies_deleted_at')
            ->where(fn (Builder $q) => $q
                ->whereHas('listing', fn (Builder $l) => $l->withoutGlobalScopes()->whereIn('status', $ended)
                    ->where(fn (Builder $w) => $w->where('sold_at', '<', $cutoff)
                        ->orWhere(fn (Builder $x) => $x->whereNull('sold_at')->where('withdrawn_at', '<', $cutoff))
                        ->orWhere(fn (Builder $x) => $x->whereNull('sold_at')->whereNull('withdrawn_at')->where('updated_at', '<', $cutoff))))
                ->orWhere(fn (Builder $q) => $q->whereNull('listing_id')->where('last_message_at', '<', $cutoff)))
            ->chunkById(200, function ($conversations) use (&$count): void {
                foreach ($conversations as $conversation) {
                    DB::transaction(function () use ($conversation): void {
                        $conversation->messages()->update(['body' => self::DELETED, 'meta' => null, 'error' => null]);
                        $conversation->forceFill(['bodies_deleted_at' => now(), 'subject' => null, 'assistant_note' => null])->save();
                    });
                    $count++;
                }
            });

        $this->info("Deleted message bodies in {$count} conversations.");
        $this->info('Deleted '.app(FinanceProofs::class)->deleteOldFiles().' finance letters older than '.(int) config('verification.finance_keep_days', 90).' days.');

        return self::SUCCESS;
    }
}
