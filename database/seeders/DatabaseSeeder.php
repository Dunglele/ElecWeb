<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the ElecWeb HUIT database.
     */
    public function run(): void
    {
        $this->call([
            RbacSeeder::class,
            CatalogSeeder::class,
            CatalogMetaSeeder::class,
            VnAdminUnitSeeder::class,
            DemoActivitySeeder::class,
        ]);
    }
}
