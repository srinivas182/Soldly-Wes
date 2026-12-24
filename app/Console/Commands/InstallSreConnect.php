<?php

namespace App\Console\Commands;

use App\Domain\Developer\Models\AppClient;
use App\Domain\Sre\SreConnect;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Sets up "Connect Soldly" for socialrealestate.ai (Sprint 63.1): SRE as a trusted partner app with its
 * redirect and webhook addresses. Secrets are printed once, the first time, for SRE's secret store.
 */
class InstallSreConnect extends Command
{
    protected $signature = 'soldly:sre:connect-install {--owner= : Email of the HQ super admin who owns the app}';

    protected $description = 'Set up socialrealestate.ai as a trusted partner app (its Connect button)';

    public function handle(SreConnect $sre): int
    {
        $owner = $this->option('owner') !== null
            ? User::query()->where('email', (string) $this->option('owner'))->first()
            : User::query()->where('platform_role', 'super_admin')->orderBy('id')->first();
        if ($owner === null || ! $owner->isSuperAdmin()) {
            $this->error('Name an HQ super admin with --owner=email.');

            return self::FAILURE;
        }
        /** @var list<string> $redirects */
        $redirects = (array) config('sre.connect_redirect_uris', []);
        if ($redirects === []) {
            $this->error('Set SRE_CONNECT_REDIRECT_URIS to SRE\'s return address (comma separated for more than one).');

            return self::FAILURE;
        }
        $webhook = config('sre.connect_webhook_url');
        $result = $sre->install($owner, $redirects, is_string($webhook) && $webhook !== '' ? $webhook : null);
        $app = $result['app'];
        $live = AppClient::query()->where('developer_app_id', $app->id)->where('environment', 'live')->value('client_id');
        $sandbox = AppClient::query()->where('developer_app_id', $app->id)->where('environment', 'sandbox')->value('client_id');

        $this->info('socialrealestate.ai is set up as a trusted partner app.');
        $this->line('Live client ID:    '.$live);
        $this->line('Sandbox client ID: '.$sandbox);
        $this->line('Redirect addresses: '.implode(', ', $redirects));
        $this->line('Webhook address:    '.($webhook ?: 'none'));
        if ($result['secrets'] !== null) {
            $this->warn('Give these to the SRE team for its secret store. They are not shown again:');
            $this->line('Live client secret:    '.$result['secrets']['live']);
            $this->line('Sandbox client secret: '.$result['secrets']['sandbox']);
            $this->line('Webhook signing secret: '.$result['secrets']['webhook']);
        } else {
            $this->line('Secrets were made the first time and are not shown again. Roll them in the developer portal if needed.');
        }

        return self::SUCCESS;
    }
}
