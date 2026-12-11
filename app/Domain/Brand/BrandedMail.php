<?php

namespace App\Domain\Brand;

use App\Domain\Agency\Models\Agency;
use App\Domain\Messaging\EmailDomains;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Emails an agency sends to owners and buyers, in the agency's brand kit: its logo and colour in
 * the header, its colour on the button, and its licensee details and disclaimer at the foot.
 * Use it in place of `new MailMessage` and build the message as usual.
 */
class BrandedMail
{
    public static function for(?Agency $agency, ?int $officeId = null): MailMessage
    {
        $brand = app(BrandKits::class)->resolve($agency, $officeId);

        return (new MailMessage)
            // The agency's own sending domain once verified (Sprint 12.4), otherwise SoldSolo's.
            ->from(EmailDomains::fromAddress($agency), $brand->name)
            ->view(['html' => 'mail.branded', 'text' => 'mail.branded-text'], ['brand' => [
                'name' => $brand->name,
                'colour' => $brand->colour(),
                'text_on' => $brand->textOn(),
                'logo_url' => $brand->logoUrl() !== null ? url($brand->logoUrl()) : null,
                'font' => Fonts::LIST[$brand->bodyFont]['css'],
                'heading_font' => Fonts::LIST[$brand->headingFont]['css'],
                'legal' => $brand->legalLines(),
                'disclaimer' => $brand->disclaimer,
            ]]);
    }
}
