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
        // Sprint 35.6: a seller confirmed their mobile to see an agent's services and fees.
        'services_view' => 'Viewed your services and fees',
    ];

    /** Where seller prospects come from; the rest above are buyer conversations only (Sprint 24.1). */
    public const DEAL_SOURCES = ['portal', 'storefront', 'appraisal_request', 'full_service', 'manual', 'services_view'];

    /** @return array<string, string> */
    public static function dealSources(): array
    {
        return array_intersect_key(self::SOURCES, array_flip(self::DEAL_SOURCES));
    }

    public function __construct(
        public readonly string $source,
        public readonly ?int $suburbId = null,
        public readonly ?string $propertyType = null,
        public readonly ?int $price = null,
        public readonly ?int $listingAgentId = null,
        public readonly ?int $officeId = null,
        public readonly string $state = 'NSW',
        /** The agent the owner asked for by name on the main site (Sprint 29.3). */
        public readonly ?int $requestedAgentId = null,
    ) {}

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }
}
