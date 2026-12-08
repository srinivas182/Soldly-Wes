<?php

namespace Database\Seeders;

use App\Domain\Syndication\Enums\PortalMethod;
use App\Domain\Syndication\Models\Portal;
use Illuminate\Database\Seeder;

/**
 * The portals Soldly can publish to. Safe to run again.
 */
class PortalSeeder extends Seeder
{
    public function run(): void
    {
        $portals = [
            ['key' => 'rea', 'name' => 'realestate.com.au', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.realestate.com.au'],
            ['key' => 'realcommercial', 'name' => 'realcommercial.com.au', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.realcommercial.com.au'],
            ['key' => 'domain', 'name' => 'Domain', 'method' => PortalMethod::Api, 'website' => 'https://www.domain.com.au'],
            ['key' => 'commercialrealestate', 'name' => 'commercialrealestate.com.au', 'method' => PortalMethod::Api, 'website' => 'https://www.commercialrealestate.com.au'],
            ['key' => 'homely', 'name' => 'Homely', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.homely.com.au'],
            ['key' => 'view', 'name' => 'view.com.au', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.view.com.au'],
            ['key' => 'reiwa', 'name' => 'REIWA', 'method' => PortalMethod::Reaxml, 'website' => 'https://reiwa.com.au'],
        ];

        foreach ($portals as $order => $portal) {
            Portal::query()->updateOrCreate(['key' => $portal['key']], [...$portal, 'sort_order' => $order]);
        }
    }
}
