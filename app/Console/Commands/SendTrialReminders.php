<?php

namespace App\Console\Commands;

use App\Domain\Agency\Enums\SubscriptionStatus;
use App\Domain\Agency\Models\AgencySubscription;
use App\Domain\Agency\Notifications\TrialEndingSoon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Reminds agencies on a card-free trial 7, 3 and 1 days before it ends. Each reminder is sent once. */
class SendTrialReminders extends Command
{
    protected $signature = 'soldly:trials:remind';

    protected $description = 'Email agencies whose free trial ends in 7, 3 or 1 days';

    private const DAYS = [7, 3, 1];

    public function handle(): int
    {
        $sent = 0;

        AgencySubscription::query()
            ->where('status', SubscriptionStatus::Trialing)
            ->whereNull('stripe_subscription_id')
            ->where('cancel_at_period_end', false)
            ->whereBetween('trial_ends_at', [now(), now()->addDays(max(self::DAYS))])
            ->with(['agency', 'plan'])
            ->each(function (AgencySubscription $subscription) use (&$sent): void {
                $left = $subscription->trialDaysLeft();
                $sentBefore = $subscription->trial_reminders_sent ?? [];
                // The smallest milestone at or above the days left that has not been sent yet.
                $due = collect(self::DAYS)->filter(fn (int $d) => $left !== null && $left <= $d && ! in_array($d, $sentBefore, true))->min();
                if ($due === null) {
                    return;
                }

                // Mark every milestone already passed so a late run never sends a stale reminder.
                $marked = collect(self::DAYS)->filter(fn (int $d) => $d >= $due)->merge($sentBefore)->unique()->values()->all();
                $subscription->forceFill(['trial_reminders_sent' => $marked])->save();
                Notification::send($subscription->agency->principals(), new TrialEndingSoon($subscription, (int) $left));
                $sent++;
            });

        $this->info("Sent {$sent} trial reminders.");

        return self::SUCCESS;
    }
}
