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
            ['key' => 'rea', 'name' => 'realestate.com.au', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.realestate.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'realcommercial', 'name' => 'realcommercial.com.au', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.realcommercial.com.au', 'kinds' => ['commercial', 'business'], 'default_on' => true],
            ['key' => 'domain', 'name' => 'Domain', 'method' => PortalMethod::Api, 'website' => 'https://www.domain.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'allhomes', 'name' => 'Allhomes', 'method' => PortalMethod::Api, 'website' => 'https://www.allhomes.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'commercialrealestate', 'name' => 'commercialrealestate.com.au', 'method' => PortalMethod::Api, 'website' => 'https://www.commercialrealestate.com.au', 'kinds' => ['commercial', 'business'], 'default_on' => true],
            ['key' => 'homely', 'name' => 'Homely', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.homely.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'view', 'name' => 'view.com.au', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.view.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'reiwa', 'name' => 'REIWA', 'method' => PortalMethod::Reaxml, 'website' => 'https://reiwa.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural', 'commercial', 'business'], 'states' => ['WA'], 'default_on' => true],
        ];

        foreach ($portals as $order => $portal) {
            Portal::query()->updateOrCreate(['key' => $portal['key']], [...$portal, 'sort_order' => $order]);
        }
    }
}
