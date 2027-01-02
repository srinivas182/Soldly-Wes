<?php

namespace App\Console\Commands;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Seller\Notifications\PortalPricesToCheck;
use App\Domain\Seller\Portals\PortalPrice;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Sprint 75.3 (minutes of 2 Jan 2027): on the 1st, remind super admins to check the extra portal prices. */
class PortalPricesRemind extends Command
{
    protected $signature = 'soldly:portal-prices:remind';

    protected $description = 'Remind super admins to check the extra portal prices sellers pay';

    public function handle(): int
    {
        $lines = [];
        foreach (Portal::query()->whereIn('key', (array) config('soldly.private_portals.optional'))->orderBy('sort_order')->get() as $portal) {
            /** @var Portal $portal */
            $at = PortalPrice::query()->where('portal_key', $portal->key)->max('checked_at');
            if (PortalPrice::query()->where('portal_key', $portal->key)->doesntExist()) {
                continue;
            }
            $lines[] = "{$portal->name}: ".($at === null ? 'never checked' : 'last checked '.Carbon::parse($at)->setTimezone('Australia/Sydney')->format('j F Y')).'.';
        }
        if ($lines === []) {
            $this->info('No portal prices to check.');

            return self::SUCCESS;
        }
        $admins = User::query()->where('platform_role', PlatformRole::SuperAdmin)->get();
        Notification::send($admins, new PortalPricesToCheck($lines, DB::table('portal_price_suggestions')->where('status', 'pending')->count()));
        $this->info("Sent to {$admins->count()} super admin(s).");

        return self::SUCCESS;
    }
}
