<?php

use App\Domain\Api\Webhooks\WebhookConsumer;
use App\Domain\Assistant\AssistantConsumer;
use App\Domain\Billing\PayLater\PayLaterConsumer;
use App\Domain\Buyer\AlertsConsumer;
use App\Domain\Buyer\Matching\MatchingConsumer;
use App\Domain\Campaigns\CampaignsConsumer;
use App\Domain\Cells\ListingIndexConsumer;
use App\Domain\Crm\CrmConsumer;
use App\Domain\Marketing\Consumers\MarketingConsumer;
use App\Domain\Marketplace\MarketplaceConsumer;
use App\Domain\Offer\OfferConsumer;
use App\Domain\Performance\BriefsConsumer;
use App\Domain\Plans\PlansConsumer;
use App\Domain\Sale\SaleConsumer;
use App\Domain\Seller\SuccessFees\SuccessFeeConsumer;
use App\Domain\Syndication\Consumers\SyndicationConsumer;
use App\Domain\Vault\DisclosureConsumer;

return [

    /*
    | Consumers of outbox events. Each gets its own delivery for every event it is
    | interested in, retried independently. Consumers must be idempotent.
    */
    'consumers' => [
        SyndicationConsumer::class,
        MarketingConsumer::class,
        WebhookConsumer::class,
        AssistantConsumer::class,
        OfferConsumer::class,
        DisclosureConsumer::class,
        SaleConsumer::class,
        AlertsConsumer::class,
        MatchingConsumer::class,
        MarketplaceConsumer::class,
        CampaignsConsumer::class,
        CrmConsumer::class, // Sprint 14: the agency's own CRM
        PlansConsumer::class, // Sprint 33.4: follow-up plans
        BriefsConsumer::class, // Sprint 33.7: AI lead briefs
        PayLaterConsumer::class, // Sprint 48.3: tell pay-at-settlement partners when a financed home sells
        SuccessFeeConsumer::class, // Sprint 15C.4: raise a package's success fee when the home sells
        ListingIndexConsumer::class, // Sprint 49.5: the platform-wide listing index (off until CELL_GLOBAL_INDEX)
    ],

    /* Attempts before a delivery is marked failed. */
    'max_attempts' => 8,

    /* Minutes to wait before each retry (the last value repeats). */
    'backoff_minutes' => [1, 5, 15, 60, 180, 360, 720],

    /* Deliveries handled per dispatcher run. */
    'batch_size' => 200,

    /* Days to keep fully delivered events (the Feed API change window). */
    'retention_days' => 30,

];
