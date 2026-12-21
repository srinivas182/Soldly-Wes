<?php

namespace App\Domain\Marketing\Showcase;

use App\Domain\Shared\Settings\Settings;

/**
 * "Schedule a live demo" (Sprint 52.4, owner 21 Dec 2026): HQ's booking page, such as a GoHighLevel or Calendly link,
 * set in Admin → Plans and pricing. Every "Book a demo" on the main site opens it; with none set, they open Soldly's
 * own demo page.
 */
class LiveDemo
{
    public const SETTING = 'demo.booking_url';

    /** The page our own "Book a demo" form lives on. */
    public const FALLBACK = '/demo';

    public function __construct(private readonly Settings $settings) {}

    /** The booking link HQ set, or null. */
    public function bookingUrl(): ?string
    {
        $url = trim((string) $this->settings->get(self::SETTING, ''));

        return str_starts_with($url, 'https://') ? $url : null;
    }

    /** Where "Book a demo" goes: HQ's booking page, or our own demo page. */
    public function url(): string
    {
        return $this->bookingUrl() ?? self::FALLBACK;
    }

    public function save(?string $url): void
    {
        $this->settings->set(self::SETTING, trim((string) $url));
    }
}
