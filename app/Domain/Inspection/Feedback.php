<?php

namespace App\Domain\Inspection;

/** The questions on the feedback form after an inspection. */
final class Feedback
{
    public const OPINIONS = ['love' => 'Loved it', 'like' => 'Liked it', 'not_for_me' => 'Not for me'];

    public const PRICES = ['too_high' => 'Seems too high', 'about_right' => 'About right', 'good_value' => 'Good value'];
}
