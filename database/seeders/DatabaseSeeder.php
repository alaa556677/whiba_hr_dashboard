<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles, reference data and the demo company. The dashboard logins are printed at the end.
     */
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            ReferenceDataSeeder::class,
            DemoDataSeeder::class,
        ]);
    }
}
