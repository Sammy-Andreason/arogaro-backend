<?php

namespace Database\Seeders;

use App\Models\Interest;
use Illuminate\Database\Seeder;

class InterestSeeder extends Seeder
{
    /**
     * Seed the interests members can pick from. Safe to run repeatedly.
     */
    public function run(): void
    {
        $names = [
            'Gaming', 'Art', 'Music', 'Chess', 'Travel', 'Movies', 'Book',
            'Acting', 'Sports', 'Language', 'Photography', 'Shopping', 'Painting', 'Others',
        ];

        foreach ($names as $name) {
            Interest::firstOrCreate(['name' => $name]);
        }
    }
}
