<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Demo data to try the app with (T-415). For a load test with 300
     * companies, run `php artisan db:seed --class=LoadTestSeeder`.
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
