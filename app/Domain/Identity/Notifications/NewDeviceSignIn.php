<?php

namespace App\Domain\Identity\Notifications;

use App\Domain\Identity\Devices\Devices;
use App\Domain\Identity\Devices\UserDevice;
use App\Domain\Shared\Mail\PersonalMailChannel;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "New sign-in to your account", with a "This wasn't me" button (Sprint 62.2). Sent straight away. */
class NewDeviceSignIn extends Notification
{
    public function __construct(public readonly UserDevice $device, public readonly string $secureUrl) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = Brand::name();
        $when = ($this->device->last_used_at ?? now())->timezone('Australia/Sydney')->format('l j F Y, g:i a');
        $name = $notifiable instanceof User ? $notifiable->name : null;

        return (new MailMessage)
            ->subject("New sign-in to your {$site} account")
            ->greeting(($first = PersonalMailChannel::firstName((object) ['name' => $name])) !== null ? "Hi {$first}," : 'Hi,')
            ->line("Your {$site} account was just signed in on a device it hasn't used before:")
            ->line("**{$this->device->label()}**")
            ->line("{$when} (Sydney time), from IP address {$this->device->ip_address}.")
            ->line('If this was you, you don\'t need to do anything.')
            ->action('This wasn\'t me – secure my account', $this->secureUrl)
            ->line('That signs your account out everywhere and sends you a link to set a new password. The button works for '.Devices::SECURE_LINK_DAYS.' days.')
            ->salutation("The {$site} team");
    }
}
