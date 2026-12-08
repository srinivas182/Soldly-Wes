<?php

namespace App\Domain\Billing\Events;

use App\Domain\Billing\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/** An order has been paid (or needed no payment). Listeners issue the invoice and fulfil it. */
class OrderPaid
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
