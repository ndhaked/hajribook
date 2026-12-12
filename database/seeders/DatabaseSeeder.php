<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
        ]);

        // Sample contractors and workers, only on a developer machine
        if (app()->isLocal()) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
