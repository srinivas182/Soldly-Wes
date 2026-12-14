<?php

namespace App\Domain\Marketing\Enums;

enum EnquiryType: string
{
    /** An agency asking to join or book a demo. */
    case Partner = 'partner';
    /** A question from the contact page. */
    case General = 'general';
    /** Feedback from a signed-in beta tester (Sprint 22.4). */
    case Feedback = 'feedback';
    /** Someone who left details or booked a demo in the Ask Soldly chat (Sprint 39.2). */
    case Bot = 'ask_bot';

    public function label(): string
    {
        return match ($this) {
            self::Partner => 'Agency',
            self::General => 'General',
            self::Feedback => 'Beta feedback',
            self::Bot => 'Website chat',
        };
    }
}
