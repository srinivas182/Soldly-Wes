<?php

namespace App\Console\Commands;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Seller\Notifications\FinishYourListing;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Abandoned-start recovery: one reminder 24 hours after sign-up, only for sellers who opted in
 * to emails and whose draft listing has not changed since it was created.
 */
class RemindSellers extends Command
{
    protected $signature = 'soldly:sellers:remind';

    protected $description = 'Send one reminder to sellers who have not continued their draft listing';

    public function handle(): int
    {
        $sent = 0;

        User::query()
            ->whereNull('listing_reminder_sent_at')
            ->whereBetween('created_at', [now()->subHours(72), now()->subHours(24)])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('consents')
                ->whereColumn('consents.user_id', 'users.id')
                ->where('purpose', 'marketing')
                ->whereNull('withdrawn_at'))
            ->with('signupStorefront')
            ->chunkById(100, function ($users) use (&$sent): void {
                foreach ($users as $user) {
                    /** @var User $user */
                    $listing = Listing::acrossAgencies()
                        ->where('seller_id', $user->id)
                        ->where('status', ListingStatus::Draft)
                        ->whereColumn('updated_at', 'created_at')
                        ->oldest()
                        ->first();

                    if ($listing === null) {
                        continue;
                    }

                    $user->notify(new FinishYourListing($user->signupStorefront, $listing->displayAddress()));
                    $user->forceFill(['listing_reminder_sent_at' => now()])->save();
                    $sent++;
                }
            });

        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
