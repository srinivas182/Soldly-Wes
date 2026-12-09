<?php

namespace App\Domain\Buyer\Notifications;

use App\Domain\Buyer\Models\BuyerSearch;
use Illuminate\Notifications\Messages\MailMessage;
use Symfony\Component\Mime\Email;

/**
 * The parts every alert email shares, for the Spam Act: who it is from, why the buyer gets it, and
 * working links to change how often, stop this alert, or stop every email; plus the one-click
 * unsubscribe headers mail apps show (RFC 8058).
 */
final class AlertMail
{
    public static function base(?BuyerSearch $search): string
    {
        return rtrim($search?->storefront?->url() ?? (string) config('app.url'), '/');
    }

    public static function footer(MailMessage $mail, BuyerSearch $search): MailMessage
    {
        $base = self::base($search);
        $site = $search->storefront->name ?? (string) config('app.name');

        return $mail
            ->line("You get this email because you saved the search \"{$search->label()}\" on {$site}.")
            ->line("[Change how often]({$base}/buyer-alerts/{$search->token}) · [Stop this alert]({$base}/buyer-alerts/{$search->token}/stop) · [Stop all alert emails]({$base}/buyer-alerts/{$search->token}?all=1)")
            ->withSymfonyMessage(function (Email $message) use ($base, $search): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$base}/buyer-alerts/{$search->token}/unsubscribe>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
