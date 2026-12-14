<?php

namespace App\Domain\Agency\Subscriptions;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * HQ extends one agency's free trial, usually for a move that is waiting on the old provider's
 * export (Sprint 34.4). The reason is shown to the agency, every extension is audited, and when a
 * card is already on file Stripe's first charge moves with it, so no one is charged early.
 */
class TrialExtensions
{
    public const MAX_DAYS = 60;

    public function __construct(private readonly StripeClient $stripe, private readonly AuditLogger $audit) {}

    public function extend(AgencySubscription $subscription, int $days, string $reason, User $by): AgencySubscription
    {
        if ($subscription->status !== SubscriptionStatus::Trialing || $subscription->trial_ends_at === null) {
            throw ValidationException::withMessages(['days' => 'Only an agency on a free trial can have it extended.']);
        }
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw ValidationException::withMessages(['days' => 'Extend by 1 to '.self::MAX_DAYS.' days.']);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Give the reason the agency will see.']);
        }
        $from = $subscription->trial_ends_at->copy();
        $to = $from->copy()->max(now())->addDays($days);
        if ($subscription->stripe_subscription_id !== null) {
            if (! $this->stripe->configured()) {
                throw ValidationException::withMessages(['days' => 'Stripe isn\'t set up here, so this trial can\'t be moved.']);
            }
            $this->stripe->post('/v1/subscriptions/'.$subscription->stripe_subscription_id, ['trial_end' => $to->getTimestamp(), 'proration_behavior' => 'none'],
                idempotencyKey: 'trial-extend-'.$subscription->id.'-'.$to->getTimestamp());
        }
        $extensions = $subscription->trial_extensions ?? [];
        $extensions[] = ['days' => $days, 'reason' => mb_substr($reason, 0, 300), 'from' => $from->toIso8601String(), 'to' => $to->toIso8601String(), 'by' => $by->name, 'at' => now()->toIso8601String()];
        $subscription->forceFill(['trial_ends_at' => $to, 'trial_extensions' => $extensions, 'trial_reminders_sent' => []])->save();
        $this->audit->log('subscription.trial_extended', $subscription, ['trial_ends_at' => $from->toIso8601String()], ['trial_ends_at' => $to->toIso8601String(), 'days' => $days, 'reason' => Str::limit($reason, 300)], $by);

        return $subscription;
    }
}
