<?php

namespace App\Domain\Crm\Connectors;

use RuntimeException;

/** The CRM is down, busy or over its limit: try again later. */
class CrmUnavailable extends RuntimeException {}
