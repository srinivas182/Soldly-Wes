<?php

namespace App\Console\Commands;

use App\Domain\Buyer\Push\WebPush;
use Illuminate\Console\Command;

/** Makes a VAPID key pair for web push. Put the two values in the environment. */
class MakePushKeys extends Command
{
    protected $signature = 'soldly:push:keys';

    protected $description = 'Make a VAPID key pair for web push alerts';

    public function handle(): int
    {
        $keys = WebPush::generateKeys();
        $this->line('SOLDLY_VAPID_PUBLIC_KEY='.$keys['public']);
        $this->line('SOLDLY_VAPID_PRIVATE_KEY='.$keys['private']);

        return self::SUCCESS;
    }
}
