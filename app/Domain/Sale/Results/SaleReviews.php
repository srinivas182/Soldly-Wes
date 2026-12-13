<?php

namespace App\Domain\Sale\Results;

use App\Domain\Agency\Models\Agency;
use App\Domain\Sale\Models\Sale;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Verified reviews (Sprint 17.2). After settlement the seller (and, by default, the buyer) is asked
 * to review the agency that sold the home, or SoldSolo for a private sale. Reviews go live as written;
 * the agency can reply and can report one that breaks the rules, but only moderation removes it.
 */
class SaleReviews
{
    public const REMIND_AFTER_DAYS = 7;

    public const ASK_WITHIN_DAYS = 45;

    public function __construct(private readonly Settings $settings, private readonly AuditLogger $audit, private readonly SaleResults $results) {}

    /** Ask for reviews of sales settled at least a day ago, and remind once a week later. */
    public function ask(): int
    {
        $sent = 0;
        Sale::query()->with(['listing', 'buyer'])->where('status', 'settled')
            ->whereBetween('settled_at', [now()->subDays(self::ASK_WITHIN_DAYS), now()->subDay()])
            ->each(function (Sale $sale) use (&$sent): void {
                $listing = $sale->listing;
                $seller = $listing->seller;
                if ($seller !== null) {
                    $sent += (int) $this->request($sale, 'seller', $seller->email, $seller->name, $seller->id, null);
                }
                $buyer = $sale->buyer;
                if ((bool) $this->settings->get('results.ask_buyers', true) && $buyer !== null && filled($buyer->email)) {
                    $sent += (int) $this->request($sale, 'buyer', (string) $buyer->email, $buyer->displayName(), null, $buyer->id);
                }
            });
        SaleReview::query()->where('status', 'requested')->whereNull('reminded_at')->where('requested_at', '<=', now()->subDays(self::REMIND_AFTER_DAYS))
            ->each(function (SaleReview $review): void {
                $token = Str::random(40);
                $review->forceFill(['reminded_at' => now(), 'token_hash' => hash('sha256', $token)])->save();
                Notification::route('mail', $review->email)->notify(new SaleReviewRequest($review, url('/reviews/'.$token), true));
            });

        return $sent;
    }

    private function request(Sale $sale, string $role, string $email, string $name, ?int $userId, ?int $contactId): bool
    {
        if (SaleReview::query()->where('sale_id', $sale->id)->where('role', $role)->exists()) {
            return false;
        }
        $token = Str::random(40);
        $review = SaleReview::query()->create([
            'sale_id' => $sale->id, 'listing_id' => $sale->listing_id, 'agency_id' => $sale->agency_id, 'role' => $role, 'user_id' => $userId, 'contact_id' => $contactId,
            'email' => Str::lower($email), 'name' => Str::limit($name, 120, ''), 'status' => 'requested', 'token_hash' => hash('sha256', $token), 'requested_at' => now(),
        ]);
        Notification::route('mail', $review->email)->notify(new SaleReviewRequest($review, url('/reviews/'.$token)));

        return true;
    }

    public function byToken(string $token): ?SaleReview
    {
        return SaleReview::query()->with(['listing', 'agency'])->where('token_hash', hash('sha256', $token))->first();
    }

    /** Who is being reviewed. */
    public static function subject(SaleReview $review): string
    {
        return $review->agency_id !== null ? ($review->agency->name ?? 'the agency') : Brand::name();
    }

    public function submit(SaleReview $review, int $rating, ?string $text, ?string $name): void
    {
        if ($review->status !== 'requested') {
            throw ValidationException::withMessages(['rating' => 'This review has already been sent. Thank you.']);
        }
        $review->forceFill([
            'rating' => max(1, min(5, $rating)), 'text' => filled($text) ? Str::limit(trim(strip_tags((string) $text)), 3000, '') : null,
            'name' => filled($name) ? Str::limit(trim((string) $name), 120, '') : $review->name, 'status' => 'live', 'submitted_at' => now(),
        ])->save();
        $this->audit->log('review.submitted', $review->listing, [], ['review' => $review->id, 'rating' => $review->rating]);
        $this->results->forget($review->agency_id);
        if ($review->agency_id !== null && ($agency = Agency::query()->find($review->agency_id)) !== null) {
            Notification::send($agency->principals(), new SaleReviewPosted($review));
        }
    }

    public function reply(SaleReview $review, string $text, User $by): void
    {
        abort_unless($review->status === 'live', 422);
        $review->forceFill(['reply' => Str::limit(trim(strip_tags($text)), 2000, ''), 'replied_at' => now(), 'replied_by' => $by->id])->save();
        $this->audit->log('review.replied', $review->listing, [], ['review' => $review->id], $by);
    }

    /** The agency (or SoldSolo) thinks a review breaks the rules: it stays up until a moderator decides. */
    public function report(SaleReview $review, string $reason, User $by): void
    {
        abort_unless($review->status === 'live', 422);
        $review->forceFill(['report_reason' => Str::limit(trim($reason), 500, ''), 'reported_at' => now()])->save();
        $this->audit->log('review.reported', $review->listing, [], ['review' => $review->id, 'reason' => $review->report_reason], $by);
    }

    /** SoldSolo moderation: keep it (the report is closed) or remove it with a reason. */
    public function moderate(SaleReview $review, bool $remove, ?string $reason, User $by): void
    {
        if ($remove) {
            if (blank($reason)) {
                throw ValidationException::withMessages(['reason' => 'Say which rule it breaks.']);
            }
            $review->forceFill(['status' => 'removed', 'removed_reason' => Str::limit(trim((string) $reason), 500, ''), 'removed_at' => now(), 'removed_by' => $by->id])->save();
        } else {
            $review->forceFill(['report_reason' => null, 'reported_at' => null])->save();
        }
        $this->audit->log($remove ? 'review.removed' : 'review.kept', $review->listing, [], ['review' => $review->id, 'reason' => $reason], $by);
        $this->results->forget($review->agency_id);
    }
}
