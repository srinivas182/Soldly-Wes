<?php

namespace Database\Seeders;

use App\Domain\Storefront\Models\Storefront;
use Illuminate\Database\Seeder;

/**
 * SoldSolo's own storefront (the house storefront). Its name and domain are placeholders until
 * the consumer brand is chosen; change them with SOLDLY_HOUSE_NAME and SOLDLY_HOUSE_DOMAIN.
 */
class StorefrontSeeder extends Seeder
{
    public function run(): void
    {
        Storefront::query()->firstOrCreate(['is_house' => true], [
            'name' => (string) config('soldly.house.name'),
            'slug' => 'home',
            'tagline' => (string) config('soldly.house.tagline'),
            'primary_color' => '#1F5C4A',
        ]);
    }
}
