<?php

namespace App\Domain\Shared\Mail;

use App\Domain\Agency\Models\Agency;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Every email greets the person by name (Sprint 53.7, owner 22 Dec 2026: "all emails should be professional,
 * modern, good looking and personalized"). When an email has no greeting of its own, or only a plain "Hello",
 * and the person has a name, it opens with "Hi Sam,".
 */
class PersonalMailChannel extends MailChannel
{
    private ?object $notifiable = null;

    public function send($notifiable, Notification $notification)
    {
        $this->notifiable = $notifiable;
        $brand = app(MailBrand::class);
        $agency = self::agencyFor($notification, $notifiable);
        if ($agency !== null && ! self::isTeam($notifiable, $agency)) {
            $brand->forAgency($agency);
        }
        try {
            return parent::send($notifiable, $notification);
        } finally {
            $this->notifiable = null;
            $brand->platform();
        }
    }

    /**
     * The agency an email is about, from what the notification carries: an agency, or a listing, booking,
     * enquiry, offer or other record that belongs to one (Sprint 53.7).
     */
    public static function agencyFor(Notification $notification, ?object $notifiable = null): ?Agency
    {
        // Messages to an agency's buyers and owners say which agency they come from (BuyerMessages::email).
        if ($notifiable instanceof AnonymousNotifiable && is_numeric($notifiable->routes['agency'] ?? null)) {
            return Agency::query()->find((int) $notifiable->routes['agency']);
        }
        // A buyer or owner record of the agency's own (a contact), not a person with a login.
        if ($notifiable instanceof Model && ! $notifiable instanceof User && is_numeric($notifiable->getAttribute('agency_id'))) {
            return Agency::query()->find((int) $notifiable->getAttribute('agency_id'));
        }
        foreach (get_object_vars($notification) as $value) {
            if ($value instanceof Agency) {
                return $value;
            }
            if ($value instanceof Model && is_numeric($value->getAttribute('agency_id'))) {
                return Agency::query()->find((int) $value->getAttribute('agency_id'));
            }
        }

        return null;
    }

    /** The agency's own people and head office get the platform's look: it's their software, not the agency's brand. */
    private static function isTeam(object $notifiable, Agency $agency): bool
    {
        if (! $notifiable instanceof User) {
            return false;
        }

        return $notifiable->platform_role !== null || $agency->memberships()->where('user_id', $notifiable->id)->exists();
    }

    protected function buildView($message)
    {
        if ($message instanceof MailMessage) {
            $greeting = trim((string) $message->greeting);
            $plain = $greeting === '' || in_array(strtolower(rtrim($greeting, ',!')), ['hello', 'hi', 'hello there'], true);
            $first = self::firstName($this->notifiable);
            if ($plain && $first !== null) {
                $message->greeting("Hi {$first},");
            }
            // In the agency's name: "Northbank Property via Soldly", and replies go to the agency.
            $brand = app(MailBrand::class);
            if ($brand->agency) {
                if ($message->from === []) {
                    $message->from((string) config('mail.from.address'), $brand->name.' via '.Brand::name());
                }
                if ($message->replyTo === [] && $brand->replyTo !== null) {
                    $message->replyTo($brand->replyTo, $brand->name);
                }
            }
        }

        return parent::buildView($message);
    }

    /** The first name of whoever the email goes to, when there is one. */
    public static function firstName(?object $notifiable): ?string
    {
        $name = $notifiable !== null && isset($notifiable->name) && is_string($notifiable->name) ? trim($notifiable->name) : '';
        // An email sent to an address with a name: Notification::route('mail', [email => name]).
        if ($name === '' && $notifiable instanceof AnonymousNotifiable && is_array($notifiable->routes['mail'] ?? null)) {
            $named = array_values(array_filter($notifiable->routes['mail'], fn ($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH));
            $name = is_string($named[0] ?? null) ? trim($named[0]) : '';
        }
        $first = $name !== '' ? explode(' ', $name)[0] : '';

        return $first !== '' && ! str_contains($first, '@') ? $first : null;
    }
}
