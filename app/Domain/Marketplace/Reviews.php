<?php

namespace App\Domain\Marketplace;

use App\Domain\Marketplace\Models\AgencyReview;
use App\Domain\Marketplace\Models\HelpTask;
use App\Domain\Marketplace\Notifications\HelpTaskNotice;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Verified reviews (decision 9): only the seller who booked, only for a confirmed job, within 30
 * days; the agency replies once; SoldSolo removes a review only for abuse, personal information or a
 * conflict of interest, and logs why.
 */
class Reviews
{
    public const REMOVAL_REASONS = [
        'abuse' => 'Abusive or offensive',
        'personal' => 'Contains personal information',
        'conflict' => 'Conflict of interest',
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly AgencyStats $stats, private readonly HelpBookings $bookings) {}

    public function canReview(HelpTask $task): bool
    {
        return $task->status === 'confirmed' && $task->agency_id !== null && $task->confirmed_at !== null
            && $task->confirmed_at->isAfter(now()->subDays((int) config('marketplace.review_days', 30)))
            && ! AgencyReview::query()->where('help_task_id', $task->id)->exists();
    }

    public function write(HelpTask $task, User $seller, int $stars, ?string $text): AgencyReview
    {
        if ($task->seller_id !== $seller->id || ! $this->canReview($task)) {
            throw ValidationException::withMessages(['stars' => 'You can review a job once, within '.(int) config('marketplace.review_days', 30).' days of confirming it.']);
        }
        $review = AgencyReview::query()->create([
            'help_task_id' => $task->id, 'agency_id' => (int) $task->agency_id, 'agent_profile_id' => $task->agent_profile_id, 'seller_id' => $seller->id,
            'stars' => max(1, min(5, $stars)), 'text' => $text !== null && trim($text) !== '' ? trim($text) : null, 'task_type' => $task->task_type,
            'suburb' => $task->listing->suburb_name ?? $task->estimate?->suburb?->name, 'status' => 'live',
        ]);
        $this->stats->forget((int) $task->agency_id);
        $this->audit->log('agency_review.written', $review, [], ['stars' => $review->stars], $seller);
        Notification::send($this->bookings->agencyPeople((int) $task->agency_id), new HelpTaskNotice($task, "New review: {$review->stars} stars for {$task->label()}", [
            $review->text ?? 'No words, just stars.', 'You can reply once, publicly.',
        ], url('/agency/help/reports'), 'Reply'));

        return $review;
    }

    public function reply(AgencyReview $review, User $by, string $text): void
    {
        if ($review->reply !== null) {
            throw ValidationException::withMessages(['reply' => 'You have already replied to this review.']);
        }
        $review->forceFill(['reply' => trim($text), 'replied_at' => now(), 'replied_by' => $by->id])->save();
        $this->audit->log('agency_review.replied', $review, [], [], $by);
    }

    /** The agency asks SoldSolo to look at a review. It stays up while SoldSolo looks. */
    public function report(AgencyReview $review, User $by, string $reason): void
    {
        $review->forceFill(['status' => 'reported', 'report_reason' => trim($reason), 'reported_at' => now()])->save();
        $this->audit->log('agency_review.reported', $review, [], ['reason' => trim($reason)], $by);
    }

    public function moderate(AgencyReview $review, User $admin, string $action, ?string $reason): void
    {
        if ($action === 'remove') {
            if (! array_key_exists((string) $reason, self::REMOVAL_REASONS)) {
                throw ValidationException::withMessages(['reason' => 'Reviews are only removed for abuse, personal information or a conflict of interest.']);
            }
            $review->forceFill(['status' => 'removed', 'removed_reason' => $reason, 'removed_at' => now(), 'removed_by' => $admin->id])->save();
        } else {
            $review->forceFill(['status' => 'live'])->save();
        }
        $this->stats->forget($review->agency_id);
        $this->audit->log('agency_review.'.($action === 'remove' ? 'removed' : 'kept'), $review, [], ['reason' => $reason, 'report' => $review->report_reason], $admin);
    }
}
