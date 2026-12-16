<?php

namespace App\Console\Commands;

use App\Domain\Analytics\Notifications\MonthlySummary;
use App\Domain\Analytics\RevenueReport;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Shared\Settings\Settings;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Sprint 15A.3: emails super admins last month's figures on the 1st, unless switched off. */
class MetricsMonthlySummary extends Command
{
    public const SETTING = 'analytics.monthly_summary';

    protected $signature = 'soldly:metrics:monthly-summary';

    protected $description = 'Email super admins last month against the month before';

    public function handle(RevenueReport $report, Settings $settings): int
    {
        if (! (bool) $settings->get(self::SETTING, true)) {
            $this->info('The monthly summary is switched off.');

            return self::SUCCESS;
        }
        $admins = User::query()->where('platform_role', PlatformRole::SuperAdmin)->get();
        if ($admins->isNotEmpty()) {
            Notification::send($admins, MonthlySummary::for($report));
        }
        $this->info("Sent to {$admins->count()} super admin(s).");

        return self::SUCCESS;
    }
}
