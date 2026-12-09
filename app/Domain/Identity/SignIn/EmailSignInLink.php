<?php

namespace App\Domain\Identity\SignIn;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailSignInLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly string $siteName, public readonly ?string $code = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Your sign-in link for {$this->siteName}")
            ->line('Use this button to sign in. It works once and expires in 15 minutes.')
            ->action('Sign in', $this->url);

        if ($this->code !== null) {
            $mail->line("Reading this on another device? Enter this code instead: {$this->code}");
        }

        return $mail->line("If you didn't ask to sign in, you can ignore this email.");
    }
}
