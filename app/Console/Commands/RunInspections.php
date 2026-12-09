<?php

namespace App\Console\Commands;

use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inspection\BuyerMessages;
use App\Domain\Inspection\Inspections;
use App\Domain\Inspection\InspectionTimes;
use App\Domain\Inspection\Models\InspectionBooking;
use App\Domain\Inspection\Notifications\InspectionUpdate;
use App\Domain\Listing\Models\Inspection;
use App\Domain\Messaging\SmsRules;
use Illuminate\Console\Command;

/**
 * Every ten minutes: reminders the day before (sent from 8am) and two hours before each
 * inspection, then follow-up half an hour after it ends.
 */
class RunInspections extends Command
{
    protected $signature = 'soldly:inspections:run';

    protected $description = 'Send inspection reminders and follow-ups';

    public function handle(Inspections $inspections, BuyerMessages $messages): int
    {
        $reminded = 0;
        $bookings = InspectionBooking::query()->with(['inspection.listing', 'contact'])->where('status', 'booked')
            ->whereHas('inspection', fn ($q) => $q->whereNull('cancelled_at')->where('starts_at', '>', now())->where('starts_at', '<=', now()->addHours(24)))
            ->get();
        foreach ($bookings as $booking) {
            $inspection = $booking->inspection;
            $contact = $booking->contact;
            if ($inspection === null || $contact === null) {
                continue;
            }
            $soon = $inspection->starts_at->lte(now()->addHours(2));
            $kind = $soon ? 'reminder_soon' : 'reminder_day';
            $column = $soon ? 'reminded_soon_at' : 'reminded_day_at';
            if ($booking->{$column} !== null || ($soon && $booking->created_at->gt(now()->subMinutes(30))) || (! $soon && $booking->created_at->gt(now()->subHours(12)))) {
                continue; // already sent, or they only just booked
            }
            if (! $soon && SmsRules::inQuietHours()) {
                continue; // the day-before reminder waits for the morning
            }
            $messages->email($contact, new InspectionUpdate($booking, $kind));
            [, $line] = InspectionUpdate::text($kind, InspectionTimes::where($inspection->listing), InspectionTimes::label($inspection), null);
            $conversation = $booking->conversation_id !== null ? Conversation::query()->find($booking->conversation_id) : null;
            $messages->text($contact, $conversation, $line, urgent: $soon);
            $booking->forceFill([$column => now()] + ($soon ? ['reminded_day_at' => $booking->reminded_day_at ?? now()] : []))->save();
            $reminded++;
        }

        $done = Inspection::query()->with('listing')->whereNull('cancelled_at')->whereNull('followed_up_at')
            ->where('ends_at', '<=', now()->subMinutes(30))->where('ends_at', '>=', now()->subDays(2))->get();
        foreach ($done as $inspection) {
            $inspections->followUp($inspection);
        }
        $this->info("{$reminded} reminders, {$done->count()} follow-ups.");

        return self::SUCCESS;
    }
}
