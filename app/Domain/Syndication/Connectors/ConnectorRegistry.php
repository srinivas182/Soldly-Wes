<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\Portal;

/** Picks how a listing reaches a portal. */
class ConnectorRegistry
{
    public function for(Portal $portal, ?AgencyPortalAccount $account): PortalConnector
    {
        return match ($portal->connector) {
            'rea' => app(ReaConnector::class),
            'domain' => app(DomainConnector::class),
            'sre' => app(SreConnector::class),
            'listingloop' => app(ListingLoopConnector::class),
            'juwai' => app(JuwaiConnector::class),
            default => ($account?->settings['delivery'] ?? $portal->settings['delivery'] ?? 'feed') === 'ftp'
                ? app(ReaxmlFtpConnector::class)
                : app(PullFeedConnector::class),
        };
    }
}
