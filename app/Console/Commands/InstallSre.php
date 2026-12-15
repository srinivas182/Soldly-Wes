<?php

namespace App\Console\Commands;

use App\Domain\Api\ApiClients;
use App\Domain\Api\Webhooks\Webhooks;
use App\Domain\Sre\SreMemberships;
use App\Domain\Syndication\Models\Portal;
use Illuminate\Console\Command;

/**
 * One-off set-up for socialrealestate.ai: its Listings API client (pre-approved for every linked
 * member) and the webhook that sends it members' listing events. Prints the secrets once, to hand
 * to the SRE team.
 */
class InstallSre extends Command
{
    protected $signature = 'soldly:sre:install {--url= : Where SRE receives SoldSolo webhooks}';

    protected $description = 'Create the socialrealestate.ai API client and webhook';

    public function handle(ApiClients $clients, Webhooks $webhooks): int
    {
        $portal = Portal::query()->where('connector', 'sre')->first();
        if ($portal === null) {
            $this->error('Run the portal seeder first (php artisan db:seed --class=PortalSeeder).');

            return self::FAILURE;
        }
        if (SreMemberships::apiClient() !== null) {
            $this->warn('socialrealestate.ai is already set up. Change its secret or webhook in the database if needed.');

            return self::SUCCESS;
        }

        ['client' => $client, 'secret' => $secret] = $clients->create(null, 'socialrealestate.ai', ['listings:read', 'listings:changes', 'listings:status', 'webhooks', 'referrers'], null, $portal->id);
        ['secret' => $signing] = $webhooks->create($client, (string) ($this->option('url') ?: config('sre.webhook_url')), Webhooks::EVENTS, null);

        $this->table(['For the SRE team', 'Value'], [
            ['Client ID', $client->client_id],
            ['Client secret', $secret],
            ['Webhook signing secret', $signing],
        ]);
        $this->info('Shown once. Store them in SRE’s secret store now.');

        return self::SUCCESS;
    }
}
