<?php

namespace App\Domain\Crm\Connectors;

use RuntimeException;

/** The CRM refused this record or these details. The message is plain English, for the agency. */
class CrmRejected extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
