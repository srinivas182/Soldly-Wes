<?php

namespace App\Domain\Partners\Notifications;

use App\Domain\Partners\Models\PartnerPayout;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A partner payout is ready, paid, or couldn't be sent (Sprint 40.3). */
class PartnerPayoutNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly PartnerPayout $payout, public readonly string $what) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = '$'.number_format($this->payout->amount_cents / 100, 2);
        $area = $this->payout->partner->kind === 'agency' ? 'agency' : ($this->payout->partner->kind === 'agent' ? 'agent' : 'partner');
        $mail = (new MailMessage)->greeting('Hi,');
        $mail = match ($this->what) {
            'paid' => $mail->subject("Your {$amount} referral payout is on its way")->line("We’ve paid {$amount} in referral commission. Statement {$this->payout->statement_number}."),
            'failed' => $mail->subject('We couldn’t pay your referral commission yet')
                ->line("Your {$amount} payout couldn’t be sent: ".($this->payout->error ?? 'please check your payout details').'.')
                ->line('Add your ABN and payout details on your Refer and earn page, and we’ll send it with the next run.'),
            default => $mail->subject("Your {$amount} referral payout is ready")->line("You’ve earned {$amount} in referral commission. It will be paid once ".Brand::name().' approves it.'),
        };

        return $mail->action('Open Refer and earn', url('/'.$area.'/partner'))->line('Thank you for spreading the word.');
    }
}
