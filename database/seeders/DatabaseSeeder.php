<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            GeoSeeder::class,
            VehicleLookupSeeder::class,
            BrandSeeder::class,
            SettingsSeeder::class,
        ]);
    }
}
