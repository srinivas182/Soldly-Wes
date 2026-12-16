<?php

namespace App\Console\Commands;

use App\Domain\Sre\SreBilling;
use App\Domain\Sre\SreOrder;
use App\Domain\Sre\SrePackages;
use Illuminate\Console\Command;

/** SRE payments (Sprint 48.2): try failed cards again, cancel unpaid orders after 7 days, and send paid orders SRE couldn't take. */
class SrePaymentsSweep extends Command
{
    protected $signature = 'soldly:sre:payments';

    protected $description = 'Retry, cancel and send SRE package payments';

    public function handle(SreBilling $billing, SrePackages $packages): int
    {
        $r = $billing->sweep();
        $sent = 0;
        foreach (SreOrder::query()->where('status', 'paid')->get() as $order) {
            if ($packages->send($order)->status !== 'paid') {
                $sent++;
            }
        }
        $this->info("Retried {$r['retried']}, cancelled {$r['cancelled']}, sent {$sent}.");

        return self::SUCCESS;
    }
}
