<?php

namespace App\Domain\Syndication\Connectors;

use RuntimeException;

/** The portal could not be reached or failed on its side; the send is retried. */
class PortalUnavailable extends RuntimeException {}
