<?php

namespace App\Domain\Mcs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Monday email to HQ: what the MCS card did last week (Sprint 35.5). */
class McsWeeklySummary extends Notification
{
    use Queueable;

    /** @param  array{shown: int, book_clicked: int, booked: int, never: int, referral_booked: int, book_rate: float|null, best: string|null, seen_pct: float|null, won_cents: int, won: int}  $s */
    public function __construct(public readonly array $s) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $s = $this->s;
        $mail = (new MailMessage)->subject('MCS last week: '.$s['booked'].' booked, '.$s['shown'].' cards shown')
            ->line("Cards shown: {$s['shown']}. Clicked Book: {$s['book_clicked']}".($s['book_rate'] !== null ? " ({$s['book_rate']}%)" : '').". Booked: {$s['booked']}.")
            ->line("Turned MCS off: {$s['never']}. Referrals booked: {$s['referral_booked']}.");
        if ($s['best'] !== null) {
            $mail->line("Best theme by Book rate: {$s['best']}.");
        }
        if ($s['seen_pct'] !== null) {
            $mail->line("Accounts that have seen MCS so far: {$s['seen_pct']}%.");
        }
        if ($s['won'] > 0) {
            $mail->line("Projects won: {$s['won']}, worth $".number_format($s['won_cents'] / 100).'.');
        }

        return $mail->action('See results', url('/admin/mcs/results'));
    }
}
