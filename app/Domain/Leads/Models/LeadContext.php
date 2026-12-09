<?php

namespace App\Domain\Leads\Models;

/** What the router knows about a lead: where it came from, the property and its listing agent. */
final class LeadContext
{
    public const SOURCES = [
        'portal' => 'Portal enquiry',
        'storefront' => 'Website enquiry',
        'appraisal_request' => 'Appraisal request',
        'full_service' => 'Private seller moving to full service',
        'manual' => 'Added by the team',
    ];

    public function __construct(
        public readonly string $source,
        public readonly ?int $suburbId = null,
        public readonly ?string $propertyType = null,
        public readonly ?int $price = null,
        public readonly ?int $listingAgentId = null,
        public readonly ?int $officeId = null,
        public readonly string $state = 'NSW',
    ) {}

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }
}
