<?php

namespace App\Domain\Rental;

use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Rental\Models\RentalApplication;
use App\Domain\Rental\Notifications\RentalApplicationDecided;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Choosing a tenant (Sprint 17.4): shortlist, approve one with a message, and let the others know
 * politely. Applicants never see the reasons for a decline. Each decision starts the 90-day clock
 * on the application's documents.
 */
class TenantSelection
{
    public function __construct(private readonly RentalApplications $applications, private readonly AuditLogger $audit, private readonly Outbox $outbox) {}

    public function shortlist(RentalApplication $application, bool $on, User $by): void
    {
        abort_unless(in_array($application->status, RentalApplication::OPEN, true), 422);
        $application->forceFill(['status' => $on ? 'shortlisted' : 'submitted'])->save();
        $this->audit->log($on ? 'rental.shortlisted' : 'rental.unshortlisted', $application->listing, [], ['application' => $application->id], $by);
    }

    public function approve(RentalApplication $application, User $by, ?string $message, bool $offMarket, bool $declineOthers): void
    {
        abort_unless(in_array($application->status, RentalApplication::OPEN, true), 422);
        $listing = $application->listing;
        $others = collect();
        DB::transaction(function () use ($application, $by, $message, $offMarket, $declineOthers, $listing, &$others): void {
            $application->forceFill(['status' => 'approved', 'decided_at' => now(), 'decided_by' => $by->id, 'decision_message' => $this->clean($message)])->save();
            if ($offMarket && $listing !== null && $listing->status->canMoveTo(ListingStatus::Leased)) {
                $listing->moveTo(ListingStatus::Leased);
            }
            if ($declineOthers) {
                $others = RentalApplication::query()->where('listing_id', $application->listing_id)->whereKeyNot($application->id)->whereIn('status', RentalApplication::OPEN)->get();
                foreach ($others as $other) {
                    $other->forceFill(['status' => 'declined', 'decided_at' => now(), 'decided_by' => $by->id])->save();
                }
            }
        });
        $this->audit->log('rental.approved', $listing, [], ['application' => $application->id, 'declined_others' => $others->count()], $by);
        $this->outbox->record('rental_application', $application->id, 'rental_application.approved', ['listing_id' => $application->listing_id], $application->agency_id);
        foreach ([$application, ...$others->all()] as $decided) {
            $this->applications->scheduleDeletion($decided);
            Notification::route('mail', (string) ($decided->snapshot['email'] ?? ''))->notify(new RentalApplicationDecided($decided));
        }
    }

    /** The note is kept for the landlord's records only; the applicant gets a kind, general message. */
    public function decline(RentalApplication $application, User $by, ?string $note): void
    {
        abort_unless(in_array($application->status, RentalApplication::OPEN, true), 422);
        $application->forceFill(['status' => 'declined', 'decided_at' => now(), 'decided_by' => $by->id, 'decision_message' => $this->clean($note)])->save();
        $this->audit->log('rental.declined', $application->listing, [], ['application' => $application->id], $by);
        $this->applications->scheduleDeletion($application);
        Notification::route('mail', (string) ($application->snapshot['email'] ?? ''))->notify(new RentalApplicationDecided($application));
    }

    private function clean(?string $text): ?string
    {
        return filled($text) ? Str::limit(trim(strip_tags((string) $text)), 2000, '') : null;
    }
}
