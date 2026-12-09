<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Syndication\Enums\PortalListingStatus;

/** What happened when a listing was sent to (or removed from) a portal. */
final class DeliveryResult
{
    public function __construct(
        public readonly PortalListingStatus $status,
        public readonly ?string $message = null,
        public readonly ?string $adUrl = null,
        public readonly ?string $externalId = null,
        public readonly ?string $reportRef = null,
        public readonly ?int $responseCode = null,
    ) {}

    public static function live(?string $adUrl = null, ?string $externalId = null, ?string $message = null, ?int $code = null): self
    {
        return new self(PortalListingStatus::Live, $message, $adUrl, $externalId, null, $code);
    }

    /** Accepted; the portal reports the result later. */
    public static function sending(string $reportRef, ?string $externalId = null, ?int $code = null): self
    {
        return new self(PortalListingStatus::Sending, 'Sent; waiting for the portal to process it.', null, $externalId, $reportRef, $code);
    }

    public static function rejected(string $message, ?int $code = null): self
    {
        return new self(PortalListingStatus::Rejected, $message, null, null, null, $code);
    }

    public static function removed(?int $code = null): self
    {
        return new self(PortalListingStatus::Removed, 'Taken off the portal.', null, null, null, $code);
    }

    /** Nothing to send: the portal collects from the feed address. */
    public static function waiting(string $message): self
    {
        return new self(PortalListingStatus::Queued, $message);
    }
}
