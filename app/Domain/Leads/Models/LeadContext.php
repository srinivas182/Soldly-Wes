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
        // Sprint 23.2: named for what happened, not all "Website enquiry".
        'offer' => 'Offer',
        'inspection_booking' => 'Inspection booking',
        'inspection_request' => 'Private inspection request',
        'inspection_feedback' => 'Inspection feedback',
        'voice' => 'Phone call',
        'assistant_chat' => 'Chat on the website',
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
