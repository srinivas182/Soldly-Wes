<?php

namespace App\Domain\Billing\Events;

use App\Domain\Billing\Models\Refund;
use Illuminate\Foundation\Events\Dispatchable;

class OrderRefunded
{
    use Dispatchable;

    public function __construct(public readonly Refund $refund) {}
}
