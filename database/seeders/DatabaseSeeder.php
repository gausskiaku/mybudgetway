<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Invented demo data only. Never real people, amounts or merchants.
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
