<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Demo\Demo;
use App\Domain\Sre\SreHealth;
use App\Domain\Syndication\Connectors\ClientCredentials;
use App\Domain\Syndication\Connectors\PortalUnavailable;
use App\Models\User;
use App\Support\Brand;

/**
 * socialrealestate.ai (Sprint 29.8): SoldSolo signs in to SRE's partner API, SRE has access to
 * SoldSolo's listings, deliveries to SRE in the past 24 hours, and the last event SRE sent.
 */
class SreTest implements IntegrationTest
{
    public function __construct(private readonly ClientCredentials $credentials, private readonly SreHealth $health) {}

    public function run(array $input, User $by): array
    {
        $secret = (string) config('sre.client_secret');
        if ($secret === '') {
            return ['ok' => false, 'message' => 'Add '.Brand::name().'\'s client secret on socialrealestate.ai first, and save.'];
        }
        $base = (string) config('sre.base_url');
        $host = (string) parse_url($base, PHP_URL_HOST);
        $parts = [];
        $ok = true;

        if (Demo::enabled() && ! Demo::mayReach('POST', $host)) {
            $parts[] = 'Demo mode: socialrealestate.ai is not contacted, so sign-in was not checked.';
        } else {
            try {
                $this->credentials->token($base.'/oauth/token', (string) config('sre.client_id'), $secret);
                $parts[] = 'Signed in to socialrealestate.ai.';
            } catch (PortalUnavailable $e) {
                $ok = false;
                $parts[] = 'Could not sign in to socialrealestate.ai: '.$e->getMessage();
            }
        }

        $s = $this->health->snapshot();
        if (! $s['has_access']) {
            $ok = false;
            $parts[] = 'socialrealestate.ai has no access to '.Brand::name().'\'s listings yet: run "php artisan soldly:sre:install" once on the server and give SRE the secrets it prints.';
        } else {
            $parts[] = "Listing updates in the past 24 hours: {$s['sent']} delivered, {$s['failed']} failed.";
            if ($s['paused'] || $s['failed'] > 0) {
                $ok = false;
                $parts[] = $s['paused'] ? 'Sending is paused after repeated failures.' : 'Some updates failed; they are retried for 24 hours.';
            }
        }
        $parts[] = $s['last_event_at'] !== null
            ? 'Last event from socialrealestate.ai: '.$s['last_event_at']->setTimezone('Australia/Sydney')->format('j M g:ia').' (Sydney time).'
            : 'No events from socialrealestate.ai yet.';

        return ['ok' => $ok, 'message' => implode(' ', $parts)];
    }
}
