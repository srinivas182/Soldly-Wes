<?php

namespace App\Domain\Listing\Coach\Notifications;

use App\Domain\Listing\Coach\Models\ListingCoachCheck;
use Illuminate\Notifications\Messages\MailMessage;

/** The coach's recommendation as email lines, shared by its emails and the weekly report. */
class CoachMail
{
    public static function lines(MailMessage $mail, ListingCoachCheck $check): MailMessage
    {
        $mail->line('**'.(ListingCoachCheck::RECOMMENDATIONS[$check->recommendation] ?? 'This week').':** '.$check->headline.'.');
        foreach ($check->reasons as $reason) {
            $mail->line('- '.$reason);
        }

        return $mail;
    }
}
