<?php

namespace App\Domain\Billing\Stripe\Handlers;

use App\Domain\Billing\Models\StripeEvent;
use App\Domain\Billing\Stripe\StripeEventHandler;
use App\Domain\Marketing\Marketplace\TemplateDesigners;
use App\Domain\Network\Payouts;
use App\Domain\Partners\PartnerPayouts;
use App\Domain\Sre\SreStripe;
use App\Domain\Storefront\Payments\StripeConnect;

/** account.updated and account.application.deauthorized from agencies' connected accounts. */
class ConnectAccountChanged implements StripeEventHandler
{
    public function __construct(private readonly StripeConnect $connect, private readonly TemplateDesigners $designers) {}

    public function handle(StripeEvent $event): void
    {
        if ($event->type === 'account.application.deauthorized') {
            if ($event->account !== null) {
                $this->connect->disconnected($event->account);
            }

            return;
        }

        $this->connect->sync($event->object());
        // Template designers' Express accounts (Sprint 12.3).
        $this->designers->sync($event->object());
        // Network agents' payout accounts (Sprint 18.3).
        app(Payouts::class)->accountChanged($event->object());
        // Referral partners' payout accounts (Sprint 40.3).
        app(PartnerPayouts::class)->accountChanged($event->object());
        // socialrealestate.ai's account (Sprint 48.1).
        app(SreStripe::class)->sync($event->object());
    }
}
