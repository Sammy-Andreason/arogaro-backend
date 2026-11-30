<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Demo members and the demo admin are local-only.
     */
    public function run(): void
    {
        $this->call(InterestSeeder::class);

        if (! app()->isLocal()) {
            return;
        }

        Admin::firstOrCreate(
            ['email' => 'admin@arogaro.test'],
            ['name' => 'Demo Admin', 'password' => 'password'],
        );

        $this->call(DemoMemberSeeder::class);
    }
}
