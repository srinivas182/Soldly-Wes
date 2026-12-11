<?php

namespace Database\Seeders;

use App\Domain\Syndication\Enums\PortalMethod;
use App\Domain\Syndication\Models\Portal;
use Illuminate\Database\Seeder;

/**
 * The portals SoldSolo can publish to: the main portals, then the directory of every destination
 * that takes REAXML. Safe to run again; the SoldSolo team's edits in the admin area are kept for
 * the directory status once a portal is ready.
 */
class PortalSeeder extends Seeder
{
    public function run(): void
    {
        $portals = [
            // socialrealestate.ai (MCS's own portal) comes first: on for paid SRE members, who also
            // get a discount on SoldSolo (Sprint 5.2b).
            ['key' => 'socialrealestate', 'name' => 'socialrealestate.ai', 'method' => PortalMethod::Api, 'connector' => 'sre', 'website' => 'https://socialrealestate.ai', 'kinds' => ['residential', 'rental', 'land', 'rural', 'commercial', 'business'], 'default_on' => true],
            ['key' => 'rea', 'name' => 'realestate.com.au', 'method' => PortalMethod::Reaxml, 'connector' => 'rea', 'website' => 'https://www.realestate.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'realcommercial', 'name' => 'realcommercial.com.au', 'method' => PortalMethod::Reaxml, 'connector' => 'rea', 'group' => 'commercial', 'website' => 'https://www.realcommercial.com.au', 'kinds' => ['commercial', 'business'], 'default_on' => true],
            ['key' => 'domain', 'name' => 'Domain', 'method' => PortalMethod::Api, 'connector' => 'domain', 'website' => 'https://www.domain.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'allhomes', 'name' => 'Allhomes', 'method' => PortalMethod::Api, 'connector' => 'domain', 'website' => 'https://www.allhomes.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'commercialrealestate', 'name' => 'commercialrealestate.com.au', 'method' => PortalMethod::Api, 'connector' => 'domain', 'group' => 'commercial', 'website' => 'https://www.commercialrealestate.com.au', 'kinds' => ['commercial', 'business'], 'default_on' => true],
            ['key' => 'homely', 'name' => 'Homely', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.homely.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'view', 'name' => 'view.com.au', 'method' => PortalMethod::Reaxml, 'website' => 'https://www.view.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'default_on' => true],
            ['key' => 'reiwa', 'name' => 'REIWA', 'method' => PortalMethod::Reaxml, 'website' => 'https://reiwa.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural', 'commercial', 'business'], 'states' => ['WA'], 'default_on' => true],
            // New Zealand portals are listed for a later expansion and hidden from agencies for now.
            // The directory: listed so agencies can switch them on; each shows as available until the
            // portal confirms SoldSolo's feed (the SoldSolo team changes it to ready in the admin area).
            ['key' => 'homesales', 'name' => 'Homesales.com.au', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.homesales.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'onthehouse', 'name' => 'Onthehouse.com.au', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.onthehouse.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'ratemyagent', 'name' => 'Rate My Agent', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.ratemyagent.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'realty', 'name' => 'Realty.com.au', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.realty.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'soho', 'name' => 'Soho', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.soho.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'homes', 'name' => 'Homes.com.au', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.homes.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'gumtree', 'name' => 'Gumtree Property', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.gumtree.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'ozhome', 'name' => 'Ozhome.com.au', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.ozhome.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'propertymate', 'name' => 'PropertyMate', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.propertymate.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'properti', 'name' => 'Properti', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://properti.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'irealty', 'name' => 'iRealty', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.irealty.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'housepro', 'name' => 'Housepro', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.housepro.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'homehound', 'name' => 'HomeHound (ReNet)', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.homehound.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'mehouse', 'name' => 'meHOUSE', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.mehouse.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'realestateinvestar', 'name' => 'Real Estate Investar', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.realestateinvestar.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'mandurah', 'name' => 'Mandurah.com.au', 'method' => PortalMethod::Reaxml, 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.mandurah.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'states' => ['WA']],
            // Listing Loop (Sprint 13.5): off-market and pre-market only, through its API once SoldSolo's provider agreement is signed.
            ['key' => 'listingloop', 'name' => 'Listing Loop (off-market and pre-market)', 'method' => PortalMethod::Api, 'connector' => 'listingloop', 'group' => 'main', 'directory_status' => 'available', 'website' => 'https://www.listingloop.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'commercialview', 'name' => 'Commercial View', 'method' => PortalMethod::Reaxml, 'group' => 'commercial', 'directory_status' => 'available', 'website' => 'https://www.commercialview.com.au', 'kinds' => ['commercial', 'business']],
            ['key' => 'businessesforsale', 'name' => 'BusinessesForSale.com', 'method' => PortalMethod::Reaxml, 'group' => 'business', 'directory_status' => 'available', 'website' => 'https://au.businessesforsale.com', 'kinds' => ['business']],
            ['key' => 'seekbusiness', 'name' => 'SEEK Business', 'method' => PortalMethod::Reaxml, 'group' => 'business', 'directory_status' => 'available', 'website' => 'https://www.seekbusiness.com.au', 'kinds' => ['business']],
            ['key' => 'business2sell', 'name' => 'Business2Sell', 'method' => PortalMethod::Reaxml, 'group' => 'business', 'directory_status' => 'available', 'website' => 'https://www.business2sell.com.au', 'kinds' => ['business']],
            ['key' => 'bsale', 'name' => 'Bsale', 'method' => PortalMethod::Reaxml, 'group' => 'business', 'directory_status' => 'available', 'website' => 'https://www.bsale.com.au', 'kinds' => ['business']],
            ['key' => 'anybusiness', 'name' => 'AnyBusiness', 'method' => PortalMethod::Reaxml, 'group' => 'business', 'directory_status' => 'available', 'website' => 'https://www.anybusiness.com.au', 'kinds' => ['business']],
            ['key' => 'farmbuy', 'name' => 'Farmbuy', 'method' => PortalMethod::Reaxml, 'group' => 'rural', 'directory_status' => 'available', 'website' => 'https://www.farmbuy.com', 'kinds' => ['rural', 'land']],
            ['key' => 'farmproperty', 'name' => 'Farm Property', 'method' => PortalMethod::Reaxml, 'group' => 'rural', 'directory_status' => 'available', 'website' => 'https://www.farmproperty.com.au', 'kinds' => ['rural', 'land']],
            ['key' => 'horseproperty', 'name' => 'Horse Property', 'method' => PortalMethod::Reaxml, 'group' => 'rural', 'directory_status' => 'available', 'website' => 'https://www.horseproperty.com.au', 'kinds' => ['rural', 'land']],
            ['key' => 'houseandland', 'name' => 'House and Land.com.au', 'method' => PortalMethod::Reaxml, 'group' => 'new_homes', 'directory_status' => 'available', 'website' => 'https://www.houseandland.com.au', 'kinds' => ['residential', 'land']],
            ['key' => 'ibuildnew', 'name' => 'iBuildNew', 'method' => PortalMethod::Reaxml, 'group' => 'new_homes', 'directory_status' => 'available', 'website' => 'https://www.ibuildnew.com.au', 'kinds' => ['residential', 'land']],
            ['key' => 'developmentready', 'name' => 'Development Ready', 'method' => PortalMethod::Reaxml, 'group' => 'new_homes', 'directory_status' => 'available', 'website' => 'https://www.developmentready.com.au', 'kinds' => ['land', 'commercial']],
            ['key' => 'everyland', 'name' => 'Everyland', 'method' => PortalMethod::Reaxml, 'group' => 'new_homes', 'directory_status' => 'available', 'website' => 'https://www.everyland.com.au', 'kinds' => ['residential', 'land']],
            // Juwai (Sprint 13.5): its own XML in US dollars by FTP, for agencies with a Juwai account.
            ['key' => 'juwai', 'name' => 'Juwai (buyers in China)', 'method' => PortalMethod::Reaxml, 'connector' => 'juwai', 'group' => 'overseas', 'directory_status' => 'ready', 'website' => 'https://www.juwai.com', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'hougarden', 'name' => 'HouGarden Australia', 'method' => PortalMethod::Reaxml, 'group' => 'overseas', 'directory_status' => 'available', 'website' => 'https://www.hougarden.com', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'fang', 'name' => 'Fang.com.au', 'method' => PortalMethod::Reaxml, 'group' => 'overseas', 'directory_status' => 'available', 'website' => 'https://www.fang.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'acproperty', 'name' => 'ACproperty (Chinese marketing)', 'method' => PortalMethod::Reaxml, 'group' => 'overseas', 'directory_status' => 'available', 'website' => 'https://www.acproperty.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'eac', 'name' => 'EAC Real Estate World', 'method' => PortalMethod::Reaxml, 'group' => 'overseas', 'directory_status' => 'available', 'website' => 'https://www.eacrealestate.com', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'properstar', 'name' => 'Properstar', 'method' => PortalMethod::Reaxml, 'group' => 'overseas', 'directory_status' => 'available', 'website' => 'https://www.properstar.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'iproperty', 'name' => 'iProperty', 'method' => PortalMethod::Reaxml, 'group' => 'overseas', 'directory_status' => 'available', 'website' => 'https://www.iproperty.com.my', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'openn', 'name' => 'Openn', 'method' => PortalMethod::Reaxml, 'group' => 'auction', 'directory_status' => 'available', 'website' => 'https://openn.com.au', 'kinds' => ['residential', 'land', 'rural']],
            ['key' => 'rentcomau', 'name' => 'Rent.com.au', 'method' => PortalMethod::Reaxml, 'group' => 'rental', 'directory_status' => 'available', 'website' => 'https://www.rent.com.au', 'kinds' => ['rental']],
            ['key' => 'snug', 'name' => 'Snug', 'method' => PortalMethod::Reaxml, 'group' => 'rental', 'directory_status' => 'available', 'website' => 'https://snug.com', 'kinds' => ['rental']],
            ['key' => 'twoapply', 'name' => '2Apply', 'method' => PortalMethod::Reaxml, 'group' => 'rental', 'directory_status' => 'available', 'website' => 'https://www.2apply.com.au', 'kinds' => ['rental']],
            ['key' => 'reapitlettings', 'name' => 'Reapit Lettings (Inspect Real Estate)', 'method' => PortalMethod::Reaxml, 'group' => 'rental', 'directory_status' => 'available', 'website' => 'https://www.inspectrealestate.com.au', 'kinds' => ['rental']],
            ['key' => 'homepass', 'name' => 'Homepass', 'method' => PortalMethod::Reaxml, 'group' => 'marketing', 'directory_status' => 'available', 'website' => 'https://www.homepass.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'activepipe', 'name' => 'ActivePipe', 'method' => PortalMethod::Reaxml, 'group' => 'marketing', 'directory_status' => 'available', 'website' => 'https://www.activepipe.com', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'realbase', 'name' => 'Realbase (Campaigntrack)', 'method' => PortalMethod::Reaxml, 'group' => 'marketing', 'directory_status' => 'available', 'website' => 'https://www.realbase.io', 'kinds' => ['residential', 'rental', 'land', 'rural', 'commercial', 'business']],
            ['key' => 'printforce', 'name' => 'Printforce', 'method' => PortalMethod::Reaxml, 'group' => 'marketing', 'directory_status' => 'available', 'website' => 'https://www.printforce.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural', 'commercial', 'business']],
            ['key' => 'dripflow', 'name' => 'Dripflow', 'method' => PortalMethod::Reaxml, 'group' => 'marketing', 'directory_status' => 'available', 'website' => 'https://www.dripflow.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'followit', 'name' => 'Followit', 'method' => PortalMethod::Reaxml, 'group' => 'marketing', 'directory_status' => 'available', 'website' => 'https://www.followit.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'digitalpropertyapp', 'name' => 'Digital Property App', 'method' => PortalMethod::Reaxml, 'group' => 'marketing', 'directory_status' => 'available', 'website' => 'https://www.digitalpropertyapp.com.au', 'kinds' => ['residential', 'rental', 'land', 'rural']],
            ['key' => 'realestateconz', 'name' => 'realestate.co.nz', 'method' => PortalMethod::Reaxml, 'group' => 'new_zealand', 'directory_status' => 'available', 'website' => 'https://www.realestate.co.nz', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'states' => ['NZ'], 'is_active' => false],
            ['key' => 'trademe', 'name' => 'Trade Me Property', 'method' => PortalMethod::Reaxml, 'group' => 'new_zealand', 'directory_status' => 'available', 'website' => 'https://www.trademe.co.nz/a/property', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'states' => ['NZ'], 'is_active' => false],
            ['key' => 'oneroof', 'name' => 'OneRoof', 'method' => PortalMethod::Reaxml, 'group' => 'new_zealand', 'directory_status' => 'available', 'website' => 'https://www.oneroof.co.nz', 'kinds' => ['residential', 'rental', 'land', 'rural'], 'states' => ['NZ'], 'is_active' => false],
        ];

        foreach ($portals as $order => $portal) {
            $existing = Portal::query()->where('key', $portal['key'])->first();
            if ($existing !== null && $existing->directory_status === 'ready') {
                unset($portal['directory_status']); // never undo the team's confirmation
            }
            Portal::query()->updateOrCreate(['key' => $portal['key']], [...$portal, 'sort_order' => $order]);
        }
    }
}
