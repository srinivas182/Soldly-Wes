<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Adds the six demo private sellers' homes to a demo site that was built before Sprint 70.8 (Sprint 70.9), without
 * resetting anything: php artisan db:seed --class=Database\Seeders\DemoPrivateHomesSeeder --force
 */
class DemoPrivateHomesSeeder extends Seeder
{
    public function run(): void
    {
        $world = new DemoWorldSeeder;
        $world->setCommand($this->command);
        $world->addPrivateHomes();
    }
}
