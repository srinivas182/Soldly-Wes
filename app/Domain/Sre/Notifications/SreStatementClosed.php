<?php

namespace App\Domain\Sre\Notifications;

use App\Domain\Sre\Statements\SreStatement;
use App\Domain\Sre\Statements\SreStatements;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** The closed monthly statement, to the SRE team (Sprint 32.1). */
class SreStatementClosed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SreStatement $statement) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $month = Carbon::createFromFormat('Y-m', $this->statement->period)?->format('F Y') ?? $this->statement->period;
        $statements = app(SreStatements::class);

        return (new MailMessage)
            ->subject(''.Brand::name()." statement for {$month}")
            ->greeting('Hi,')
            ->line('Attached is '.Brand::name()."'s statement for {$month}: $".number_format(($this->statement->owed_cents - $this->statement->referral_cents) / 100, 2).' owed to socialrealestate.ai.')
            ->line('Please send your tax invoice for this amount.')
            ->attachData($statements->pdf($this->statement->period), "soldly-sre-statement-{$this->statement->period}.pdf", ['mime' => 'application/pdf'])
            ->attachData($statements->csv($this->statement->period), "soldly-sre-statement-{$this->statement->period}.csv", ['mime' => 'text/csv']);
    }
}
