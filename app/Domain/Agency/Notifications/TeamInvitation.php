<?php

namespace App\Domain\Agency\Notifications;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\AgencyInvitation;
use App\Domain\Agency\Models\AgencyMembership;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invitation to join an agency team on SoldSolo. The plain token only exists in this email. */
class TeamInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly AgencyInvitation $invitation, public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $agency = $this->invitation->agency;
        $inviter = $this->invitation->inviter?->name;
        $brand = Brand::name();

        $mail = (new MailMessage)
            ->subject("Join {$agency->name} on {$brand}")
            ->greeting('Hello,')
            ->line(($inviter !== null ? "{$inviter} has" : 'You have been')." invited you to join {$agency->name} on {$brand} as ".$this->asRole().'.');

        // Sprint 53.6 (owner, 22 Dec 2026): an agent sees what they get and who pays for their plan.
        if ($this->invitation->role === AgencyRole::Agent) {
            $mail->line("You'll have your own page on {$agency->name}'s website, the agency's listings and leads, and the {$brand} back office and app.");
            $subscription = $agency->subscription()->with('plan')->first();
            $plan = $subscription?->plan;
            if ($agency->agents_pay === AgencyMembership::PAID_BY_AGENT && $plan !== null && $plan->extra_agent_monthly_cents > 0) {
                $price = '$'.number_format($plan->extra_agent_monthly_cents / 100, $plan->extra_agent_monthly_cents % 100 === 0 ? 0 : 2);
                $free = $subscription->trial_ends_at !== null && $subscription->trial_ends_at->isFuture()
                    ? 'It is free until '.$subscription->trial_ends_at->timezone('Australia/Sydney')->format('j F Y').'. After that you'
                    : 'You';
                $mail->line("At {$agency->name}, each agent pays for their own plan. You'll be on {$plan->name}. {$free} pay {$price} a month plus GST with your own card, added on your My plan page. Cancel any time.");
            } else {
                $mail->line("{$agency->name} pays for your plan, so there is nothing for you to pay.");
            }
        }

        return $mail
            ->action('Accept the invitation', rtrim((string) config('app.url'), '/').'/invitations/'.$this->token)
            ->line('This link works for 7 days. If you were not expecting it, you can ignore this email.');
    }

    /** "an agent", "an assistant", "a principal": the role in a sentence. */
    private function asRole(): string
    {
        $role = strtolower($this->invitation->role->label());

        return (in_array($role[0] ?? '', ['a', 'e', 'i', 'o', 'u'], true) ? 'an ' : 'a ').$role;
    }
}
