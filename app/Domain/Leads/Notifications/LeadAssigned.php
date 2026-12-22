<?php

namespace App\Domain\Leads\Notifications;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Leads\Models\LeadAssignment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A lead for the agent (or, when one moved on, a note to the principal). */
class LeadAssigned extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly LeadAssignment $assignment, public readonly string $source, public readonly ?LeadAssignment $moved = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $area = $notifiable instanceof User && $notifiable->roleIn($this->assignment->agency_id) === AgencyRole::Agent ? 'agent' : 'agency';
        $url = url("/{$area}/".($this->assignment->lead_type === 'conversation' ? 'inbox/' : 'pipeline/').$this->assignment->lead_id);
        if ($this->moved !== null) {
            return (new MailMessage)->subject('A lead moved on: no reply in time')
                ->line("A {$this->source} assigned to {$this->moved->user->name} wasn't answered in time, so it went to ".($this->moved->moved_to !== null ? $this->assignment->user->name : 'nobody else').'.')
                ->action('See the lead', $url);
        }

        return (new MailMessage)->subject("New lead: {$this->source}")
            ->line("You have a new {$this->source}. Why you: {$this->reasonFor($notifiable)}.")
            ->line('Please reply by '.$this->assignment->due_at->copy()->setTimezone('Australia/Sydney')->format('g:ia D j M').', or it moves to the next agent.')
            ->action('Reply now', $url);
    }

    /** "Bayview is in your territory" rather than the agent's own name (Sprint 53.7). */
    private function reasonFor(object $notifiable): string
    {
        $name = $notifiable instanceof User ? (string) $notifiable->name : '';

        return $name !== '' ? str_replace(["{$name}'s", $name], ['your', 'you'], $this->assignment->reason) : $this->assignment->reason;
    }
}
