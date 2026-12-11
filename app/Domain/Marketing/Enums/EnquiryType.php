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

    public function label(): string
    {
        return match ($this) {
            self::Partner => 'Agency',
            self::General => 'General',
            self::Feedback => 'Beta feedback',
        };
    }
}
