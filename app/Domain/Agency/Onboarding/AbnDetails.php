<?php

namespace App\Domain\Agency\Onboarding;

/** What the Australian Business Register says about an ABN. */
final readonly class AbnDetails
{
    /**
     * @param  list<string>  $businessNames
     */
    public function __construct(
        public string $abn,
        public string $entityName,
        public bool $active,
        public bool $gstRegistered,
        public array $businessNames = [],
        public ?string $state = null,
        public ?string $postcode = null,
    ) {}

    /**
     * @return array{abn: string, entity_name: string, active: bool, gst_registered: bool, business_names: list<string>, state: string|null}
     */
    public function toArray(): array
    {
        return [
            'abn' => $this->abn,
            'entity_name' => $this->entityName,
            'active' => $this->active,
            'gst_registered' => $this->gstRegistered,
            'business_names' => $this->businessNames,
            'state' => $this->state,
        ];
    }
}
